<template>
  <div ref="frame" class="map" role="group" :aria-label="label" @keydown.esc="close">
    <div
      v-if="across"
      class="map__field"
      :style="{ '--across': `${plan.width}px`, '--tall': `${plan.height}px` }"
      @click.self="close"
    >
      <p
        v-for="column in plan.columns"
        :key="column.stage ?? 'none'"
        class="map__year"
        :data-stage="column.stage ?? 'none'"
        :style="{ '--x': `${column.x}px`, '--w': `${column.width}px` }"
      >
        {{ stageOf(column.stage) }}
        <span class="map__count">{{ number(column.count) }}</span>
      </p>

      <MapLines
        :column="plan.boxes.get(focus?.id)?.column"
        :focus="focus"
        :height="plan.height"
        :lines="plan.lines"
        :path="Boolean(chosen)"
        :stamp="`${chosen?.id ?? ''} ${across}`"
        :width="plan.width"
      />

      <MapCourse
        v-for="course in map.courses"
        :key="course.id"
        :away="!plan.boxes.has(course.id)"
        :box="plan.boxes.get(course.id) ?? whole.boxes.get(course.id)"
        :course="course"
        :faint="isFaint(course)"
        :look="plan.look"
        :said="plan.look === 'roomy' ? relation(course, chosen) : ''"
        :side="focus && isOfIt(course) ? sideOf(course, focus) : ''"
        @blur="point('')"
        @click="choose(course.id)"
        @focus="point(course.id)"
        @pointerenter="$event.pointerType === 'mouse' && point(course.id)"
        @pointerleave="point('')"
      />
    </div>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { layOut } from '@/features/requirements/lib/mapLayout'
import { pathOf, sideOf } from '@/features/requirements/lib/mapData'
import { useRequirementWords } from '@/features/requirements/model/composables/useRequirementWords'
import { useRequirements } from '@/features/requirements/model/composables/useRequirementsMap'
import MapCourse from '@/features/requirements/ui/components/map/MapCourse.vue'
import MapLines from '@/features/requirements/ui/components/map/MapLines.vue'
import { number } from '@/lib/formats'

/**
 * The courses in their years with the requirements between them. Under the
 * hand, a course lights its path; pressed, the map closes in on it: the others
 * leave, and those of the path go to their places around it.
 */
defineProps({ label: { type: String, default: '' } })

/** A hand passing over the map lights nothing. */
const REST = 90

const { map, matches, chosen, choose, close } = useRequirements()
const { stageOf, relation } = useRequirementWords()

/* ---- As wide as there is room for ------------------------------------------------------------ */

const frame = ref(null)
const across = ref(0)
const sizes = new ResizeObserver(([entry]) => {
  across.value = Math.floor(entry.contentRect.width)
})
onMounted(() => sizes.observe(frame.value))

const whole = computed(() =>
  layOut(map.value.courses, map.value.links, across.value, { stages: map.value.stages }),
)
const path = computed(() => chosen.value && pathOf(chosen.value))
const plan = computed(() => {
  if (!path.value) return whole.value
  const on = (id) => path.value.has(id)
  return layOut(
    map.value.courses.filter((course) => on(course.id)),
    map.value.links.filter((link) => on(link.from) && on(link.to)),
    across.value,
    { path: true },
  )
})

/* ---- The course being read: the one chosen, or the one under the hand ------------------------- */

const pointed = ref('')
let turn = 0
function point(id) {
  window.clearTimeout(turn)
  turn = window.setTimeout(() => (pointed.value = id), REST)
}
onBeforeUnmount(() => {
  window.clearTimeout(turn)
  sizes.disconnect()
})
watch(chosen, () => (pointed.value = ''))

const focus = computed(() => chosen.value ?? map.value.byId.get(pointed.value) ?? null)
const focused = computed(() => focus.value && pathOf(focus.value))
const isOfIt = (course) => focused.value.has(course.id)
const isFaint = (course) => {
  if (chosen.value) return false
  if (focus.value) return !isOfIt(course)
  return Boolean(matches.value) && !matches.value.has(course.id)
}
</script>

<style scoped>
.map {
  overflow: auto hidden;
  overscroll-behavior-x: contain;
}

.map__field {
  position: relative;
  inline-size: var(--across);
  block-size: var(--tall);
  overflow: clip;
  overflow-clip-margin: var(--ot-s-1);
  transition: block-size var(--ot-d-stage) var(--ot-ease-drawer);
}

.map__year {
  position: absolute;
  inset-block-start: 0;
  inset-inline-start: 0;
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: var(--ot-s-2);
  inline-size: var(--w);
  margin: 0;
  padding: 0 var(--ot-s-1) var(--ot-s-1);
  border-block-end: 1px solid var(--ot-border);
  font-size: var(--ot-t-sm);
  font-weight: 700;
  transform: translateX(calc(var(--ot-dir) * -1 * var(--x)));
  transition:
    transform var(--ot-d-stage) var(--ot-ease-drawer),
    inline-size var(--ot-d-stage) var(--ot-ease-drawer);
  animation: ot-fade var(--ot-d-stage) var(--ot-ease) both;
}

.map__count {
  font-size: var(--ot-t-xs);
  font-weight: 400;
  color: var(--ot-text-faint);
}
</style>
