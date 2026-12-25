<template>
  <div ref="scroller" class="paper ot-desk">
    <div
      v-if="across"
      ref="field"
      class="field"
      :class="{ 'is-wiring': source, 'is-carrying': carried }"
      :style="{ '--across': `${plan.width}px`, '--tall': `${plan.height}px`, zoom }"
      @click.self="source ? cancel() : board.choose('')"
      @dblclick.self="ask"
      @pointermove="source && follow($event)"
    >
      <DrawFreeHead v-if="board.free" />
      <DrawYears v-else :columns="plan.columns" :landing="landing?.stage" />
      <span
        v-if="carried && !board.free"
        class="slot"
        aria-hidden="true"
        :style="{
          '--x': `${plan.boxes.get(carried.id).x}px`,
          '--y': `${plan.boxes.get(carried.id).y}px`,
          '--w': `${plan.boxes.get(carried.id).width}px`,
          '--h': `${plan.boxes.get(carried.id).height}px`,
        }"
      ></span>

      <DrawLines
        :chosen="board.chosen"
        :height="plan.height"
        :lines="lines"
        :width="plan.width"
        @choose="board.choose"
      />
      <span
        v-for="or in ors"
        :key="or.key"
        class="or"
        aria-hidden="true"
        :style="{ '--x': `${or.x}px`, '--y': `${or.y}px` }"
      >
        {{ t('pages.requirements.or').trim() }}
      </span>

      <DrawCourse
        v-for="course in board.drawing.courses.values()"
        :key="course.id"
        :box="boxOf(course.id)"
        :chosen="board.chosen === course.id"
        :course="course"
        :held="carried?.id === course.id"
        :latest="board.latest === course.id"
        :said="saidOf(course)"
        :open="shut && source.id !== course.id ? !shut.get(course.id) : null"
        :wired="(source?.id ?? asked) === course.id"
        :wrong="Boolean(board.refused[course.id])"
        @aim="aim(course.id, $event)"
        @carry="carry($event, course.id)"
        @choose="source ? finish(course.id) : board.choose(course.id)"
        @nudge="(across, down) => nudge(course, across, down)"
        @wire="(event, way) => wire(event, course.id, way)"
      />

      <svg v-if="wired" class="wire" aria-hidden="true">
        <path :class="{ 'is-taken': wired.taken }" :d="wired.d" />
        <path v-if="wired.tip" class="wire__tip" :d="wired.tip" />
      </svg>
      <!-- Read at its own size, however small the board is made. -->
      <p
        v-if="source"
        class="tip"
        :class="[turned, { 'is-shut': refusal }]"
        role="status"
        :style="{ zoom: 1 / zoom, '--x': `${point.x * zoom}px`, '--y': `${point.y * zoom}px` }"
      >
        {{ said }}
      </p>
    </div>
  </div>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { penOf } from '@/features/requirements/lib/drawing'
import { placed, scattered } from '@/features/requirements/lib/mapLayout'
import { useBoard } from '@/features/requirements/model/composables/useDrawingBoard'
import { usePenWork } from '@/features/requirements/model/composables/usePenWork'
import { useRequirementWords } from '@/features/requirements/model/composables/useRequirementWords'
import DrawCourse from '@/features/requirements/ui/components/board/DrawCourse.vue'
import DrawFreeHead from '@/features/requirements/ui/components/board/DrawFreeHead.vue'
import DrawLines from '@/features/requirements/ui/components/board/DrawLines.vue'
import DrawYears from '@/features/requirements/ui/components/board/DrawYears.vue'
import { localName } from '@/lib/names'
import { useMedia } from '@/lib/useMedia'

/**
 * The paper: the courses in their years, or wherever they were put, the lines
 * between them, and the hand at work on them, with what the line it draws
 * would say beside it.
 */
const KEY = 'pages.requirements.board'

const props = defineProps({
  /** Small enough for all of it to be in sight. */
  whole: { type: Boolean, default: false },
})

const { t } = useI18n()
const board = useBoard()
const { stageOf } = useRequirementWords()

const scroller = ref(null)
const field = ref(null)
const across = ref(0)
const tall = ref(0)
const sizes = new ResizeObserver(([{ contentRect }]) => {
  across.value = Math.floor(contentRect.width)
  tall.value = Math.floor(contentRect.height)
})
onMounted(() => sizes.observe(scroller.value))
onBeforeUnmount(() => sizes.disconnect())

/** As small as it takes for the fullest year to stand whole, and no smaller than it can be read. */
const LEAST = 0.5
const place = (drawing, width) =>
  board.free ? scattered(drawing, width) : placed(drawing.columns, drawing.lines, width, 'board')
const zoom = computed(() => {
  if (!props.whole) return 1
  const { width, height } = place(board.drawing, across.value)
  return Math.max(LEAST, Math.min(1, tall.value / height, across.value / width))
})
const room = computed(() => across.value / zoom.value)
/** The drawing as it stands; carried over it, a course makes the others give way. */
const rest = computed(() => place(board.drawing, room.value))
const pen = usePenWork({ field, scroller, board, plan: rest, zoom })
const { source, point, over, shut, wired, wire, aim, finish, follow, cancel } = pen
const { carried, landing, carry, preview, ask } = pen
const plan = computed(() =>
  landing.value ? place(preview(board.drawing), room.value) : rest.value,
)

function boxOf(id) {
  const box = plan.value.boxes.get(id)
  if (carried.value?.id !== id) return box
  const { grip } = carried.value
  return { ...box, x: point.value.x - grip.x, y: point.value.y - grip.y }
}

/** A course says whose it is, and on the free board its year once it has one. */
function saidOf(course) {
  if (course.external) return localName(course.department)
  return board.free && course.stage !== null ? stageOf(course.stage) : ''
}

function nudge(course, across, down) {
  if (!board.free) {
    board.nudge(course.id, across, down)
    return
  }
  const { x, y } = plan.value.boxes.get(course.id)
  board.spot(course.id, { x: Math.max(0, x + across * 16), y: Math.max(0, y + down * 16) })
}

/** A line of it was let go in the open, and the card asks where it goes. */
const asked = computed(() => (board.chosen ? '' : board.adding?.tie?.id))

/** A course out of sight is brought into it: chosen from a list, or put on the board from one. */
async function show(id) {
  if (!board.drawing.courses.has(id)) return
  await nextTick()
  const node = field.value?.querySelector(`[data-course="${id}"]`)
  const [here, all] = [node, scroller.value].map((one) => one?.getBoundingClientRect())
  const outside =
    here &&
    (here.top < all.top ||
      here.bottom > all.bottom ||
      here.left < all.left ||
      here.right > all.right)
  if (outside) node.scrollIntoView({ block: 'center', inline: 'center', behavior: 'smooth' })
}
watch(() => board.chosen, show)
watch(() => board.latest, show)
// On a narrow screen the card takes from the paper: what it is about stays in sight.
let settling = 0
watch(tall, () => {
  window.clearTimeout(settling)
  settling = window.setTimeout(() => show(asked.value || board.chosen), 160)
})
onBeforeUnmount(() => window.clearTimeout(settling))

/* ---- The lines, as they are drawn --------------------------------------------------------------- */

const news = computed(
  () =>
    new Set(board.changes.filter((change) => change.what === 'drawn').map((change) => change.key)),
)
const lines = computed(() => {
  const course = board.drawing.courses.has(board.chosen) && board.chosen
  const dressed = (line) => ({
    ...line,
    pen: penOf(line),
    isNew: news.value.has(line.key),
    wrong: Boolean(isLate(line) || board.refused[line.key]),
    /** A course is chosen, and this is none of its lines. */
    faint: Boolean(course) && ![line.from, line.to].includes(course),
  })
  const pairs = board.drawing.pairs.map((pair) => ({
    ...pair,
    ...plan.value.run(pair, { pair: true, arrow: !pair.both }),
  }))
  return [...pairs, ...plan.value.lines].map(dressed)
})
/** What is needed comes in a later year than what needs it. */
function isLate(line) {
  const [from, to] = [line.from, line.to].map((id) => board.drawing.courses.get(id).stage)
  return !('both' in line) && from !== null && to !== null && from > to
}

/** Where several lines come in as one requirement: any of them will do. */
const ors = computed(() => {
  const groups = new Map()
  for (const line of plan.value.lines) {
    const key = `${line.to} ${line.soft} ${line.group}`
    groups.set(key, [...(groups.get(key) ?? []), line])
  }
  return [...groups]
    .filter(([, group]) => group.length > 1)
    .map(([key, [line]]) => {
      // On the side the line comes in from.
      const { boxes } = plan.value
      const [from, to] = [boxes.get(line.from), boxes.get(line.to)]
      const back = from.x >= to.x + to.width
      return { key, x: line.end.x + (back ? 26 : -26), y: line.end.y }
    })
})

/* ---- What the line under the hand would say ------------------------------------------------------- */

/**
 * It stays on the paper: near its end or its foot, it is on the other side of
 * the hand. A finger covers what is under it: wherever there is room, above.
 */
const ROOM = { across: 300, down: 90 }
const finger = useMedia('(hover: none)')
const turned = computed(() => {
  const { scrollLeft, scrollTop } = scroller.value
  const x = point.value.x * zoom.value - Math.abs(scrollLeft)
  const y = point.value.y * zoom.value - scrollTop
  return {
    'is-before': x > across.value - ROOM.across,
    'is-above': finger.value ? y > ROOM.down : y > tall.value - ROOM.down,
  }
})

const refusal = computed(() =>
  over.value && over.value !== source.value?.id ? shut.value?.get(over.value) : '',
)
const said = computed(() => {
  const { id, way } = source.value
  if (!over.value || over.value === id) return t(`${KEY}.dropOn.${board.pen}.${way}`)
  const [from, to] = way === 'after' ? [id, over.value] : [over.value, id]
  const names = { from: board.nameOf(from), to: board.nameOf(to) }
  return refusal.value
    ? t(`${KEY}.why.${refusal.value}`, names)
    : t(`${KEY}.says.${board.pen}`, names)
})

defineExpose({ cancel })
</script>

<style scoped>
.paper {
  min-inline-size: 0;
  min-block-size: 0;
  padding: var(--ot-s-4);
  overflow: auto;
  overscroll-behavior: contain;
}

.field {
  position: relative;
  inline-size: var(--across);
  min-block-size: max(var(--tall), 100%);
  user-select: none;
}

.field.is-wiring {
  cursor: crosshair;
}

.field.is-carrying {
  cursor: grabbing;
}

/* Where a course that is carried would stand. */
.slot {
  position: absolute;
  inset-block-start: 0;
  inset-inline-start: 0;
  inline-size: var(--w);
  block-size: var(--h);
  border: 2px dashed var(--ot-brand-300);
  border-radius: var(--ot-r-sm);
  transform: translate(calc(var(--ot-dir) * -1 * var(--x)), var(--y));
  transition: transform var(--ot-d-base) var(--ot-ease-out);
}

/* ---- Beside the lines ---- */

.or {
  position: absolute;
  inset-block-start: 0;
  inset-inline-start: 0;
  padding: 0 var(--ot-s-1);
  border-radius: var(--ot-r-xs);
  background: var(--ot-seal-wash);
  font-size: var(--ot-t-2xs);
  font-weight: 700;
  line-height: 1.5;
  color: var(--ot-seal);
  pointer-events: none;
  transform: translate(calc(var(--ot-dir) * -1 * var(--x)), var(--y))
    translate(calc(var(--ot-dir) * 50%), -50%);
}

.wire {
  position: absolute;
  inset: 0;
  z-index: 2;
  inline-size: 100%;
  block-size: 100%;
  overflow: visible;
  pointer-events: none;
}

html[dir='rtl'] .wire {
  transform: scaleX(-1);
}

.wire path:not(.wire__tip) {
  fill: none;
  stroke: var(--pen);
  stroke-width: 2.5;
  stroke-dasharray: 6 6;
  stroke-linecap: round;
  animation: wire-run 600ms linear infinite;
}

.wire__tip {
  fill: var(--pen);
}

/* It may end there: the line is whole. */
.wire path.is-taken {
  stroke-dasharray: none;
  stroke-width: 3;
}

@keyframes wire-run {
  to {
    stroke-dashoffset: -12;
  }
}

.tip {
  --at-x: calc(var(--x) + var(--ot-s-4));
  --at-y: calc(var(--y) + var(--ot-s-5));

  position: absolute;
  inset-block-start: 0;
  inset-inline-start: 0;
  z-index: 4;
  inline-size: max-content;
  max-inline-size: 280px;
  margin: 0;
  padding: var(--ot-s-1) var(--ot-s-3);
  border-radius: var(--ot-r-sm);
  background: var(--ot-brand-900);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  line-height: var(--ot-lh-base);
  color: var(--ot-on-brand);
  pointer-events: none;
  transform: translate(calc(var(--ot-dir) * -1 * var(--at-x)), var(--at-y));
}

.tip.is-before {
  --at-x: calc(var(--x) - var(--ot-s-4) - 100%);
}

.tip.is-above {
  --at-y: calc(var(--y) - var(--ot-s-3) - 100%);
}

@media (hover: none) {
  .tip.is-above {
    --at-y: calc(var(--y) - var(--ot-s-8) - 100%);
  }
}

.tip.is-shut {
  background: var(--ot-danger);
}

@media (prefers-reduced-motion: reduce) {
  .wire path {
    animation: none;
  }
}
</style>
