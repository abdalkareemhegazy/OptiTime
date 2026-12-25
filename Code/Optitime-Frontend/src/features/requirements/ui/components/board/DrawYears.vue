<template>
  <div
    v-for="column in columns"
    :key="`lane ${column.stage}`"
    class="lane"
    :class="{ 'is-landing': landing === column.stage, 'is-yearless': column.stage === null }"
    :style="{ '--x': `${column.x}px`, '--w': `${column.width}px` }"
    aria-hidden="true"
  ></div>

  <header class="years">
    <div
      v-for="column in heads"
      :key="`stage ${column.stage}`"
      class="year"
      :style="{ '--x': `${column.x}px`, '--w': `${column.width}px` }"
    >
      <div class="year__said">
        <h3 class="year__name">{{ column.name }}</h3>
        <p class="year__load">{{ column.load }}</p>
      </div>
      <AppButton
        v-if="column.stage === null"
        icon="bi bi-magic"
        size="small"
        :title="t(boardKey('toolHints.share'))"
        @click="board.share()"
      >
        {{ t(`${KEY}.shareShort`) }}
      </AppButton>
      <template v-else>
        <AppButton
          v-if="column.removable"
          :aria-label="t(`${KEY}.removeYear`, { year: stageOf(column.stage) })"
          icon="bi bi-x-lg"
          size="small"
          :title="t(`${KEY}.removeYear`, { year: stageOf(column.stage) })"
          variant="quiet"
          @click="board.dropStage()"
        />
        <AppButton
          :aria-label="t(`${KEY}.addTo`, { year: stageOf(column.stage) })"
          icon="bi bi-plus-lg"
          size="small"
          :title="t(`${KEY}.addTo`, { year: stageOf(column.stage) })"
          variant="quiet"
          @click="board.askFor(column.stage)"
        />
      </template>
    </div>

    <button
      v-if="last < board.most"
      type="button"
      class="another"
      :class="{ 'is-landing': landing === last + 1 }"
      :style="{ '--x': `${end}px` }"
      :title="t(boardKey('toolHints.year'))"
      @click="board.addStage()"
    >
      <i class="bi bi-plus-lg" aria-hidden="true"></i>
      {{ t(boardKey('anotherYear')) }}
    </button>
  </header>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import { lastStage } from '@/features/requirements/lib/drawing'
import { useBoard } from '@/features/requirements/model/composables/useDrawingBoard'
import { useRequirementWords } from '@/features/requirements/model/composables/useRequirementWords'

/**
 * The years down the board: a lane each, over it how much is taken in that
 * year and the press that puts a course in it; and at the end, another year.
 */
const KEY = 'pages.requirements.board'

const props = defineProps({
  /** As placed() gives them. */
  columns: { type: Array, required: true },
  /** The year under a course that is being carried. */
  landing: { type: Number, default: undefined },
})

const { t } = useI18n()
const board = useBoard()
const { stageOf, counted, boardKey } = useRequirementWords()

const last = computed(() => lastStage(board.drawing))
const heads = computed(() =>
  props.columns.map((column) => {
    const { ids } = board.drawing.columns.find(({ stage }) => stage === column.stage) ?? { ids: [] }
    const courses = ids.map((id) => board.drawing.courses.get(id)).filter((one) => !one.external)
    const hours = courses.reduce((sum, course) => sum + (Number(course.credit_hours) || 0), 0)
    // A plan says what a term asks of a student instead.
    const own = board.sheet.loadOf?.(courses, board.drawing, counted) ?? [
      counted('pages.requirements.courses', courses.length),
      hours && counted(`${KEY}.hours`, hours),
    ]
    // Beside the press that shares them out there is room for a word.
    if (column.stage === null) return { ...column, name: t(boardKey('noYear')), load: own[0] }
    return {
      ...column,
      name: stageOf(column.stage),
      load:
        (courses.length && own.filter(Boolean).join(' · ')) ||
        (ids.length && counted(`${KEY}.theirs`, ids.length)) ||
        t(`${KEY}.emptyYear`),
      removable: column.stage === last.value && column.stage > 1 && !ids.length,
    }
  }),
)
/** Where the years end. */
const end = computed(() => {
  const years = props.columns.filter((column) => column.stage !== null)
  const { x, width } = years.at(-1)
  return x + width
})
</script>

<style scoped>
.lane,
.year {
  position: absolute;
  inset-inline-start: 0;
  inline-size: calc(var(--w) + var(--ot-s-6));
  transform: translateX(calc(var(--ot-dir) * -1 * (var(--x) - var(--ot-s-3))));
  transition: transform var(--ot-d-slow) var(--ot-ease-drawer);
}

.lane {
  inset-block: 0;
  border-radius: var(--ot-r-md);
  background: color-mix(in oklab, var(--ot-surface) 62%, transparent);
  pointer-events: none;
}

.lane.is-yearless {
  background: color-mix(in oklab, var(--ot-seal-wash) 70%, transparent);
}

.lane.is-landing {
  background: var(--ot-brand-50);
}

/* In sight while the board scrolls. */
.years {
  position: sticky;
  inset-block-start: calc(var(--ot-s-4) * -1);
  z-index: 2;
  block-size: 0;
}

.year {
  inset-block-start: 0;
  display: flex;
  align-items: flex-start;
  padding: var(--ot-s-2) var(--ot-s-1) var(--ot-s-2) var(--ot-s-3);
  border-radius: var(--ot-r-md) var(--ot-r-md) 0 0;
  background: var(--ot-surface);
}

html[dir='rtl'] .year {
  padding-inline: var(--ot-s-3) var(--ot-s-1);
}

.year__said {
  flex: 1;
  min-inline-size: 0;
}

.year__name,
.year__load {
  margin: 0;
  line-height: var(--ot-lh-snug);
}

.year__name {
  font-size: var(--ot-t-sm);
  font-weight: 700;
}

.year__load {
  overflow: hidden;
  font-size: var(--ot-t-2xs);
  color: var(--ot-text-faint);
  text-overflow: ellipsis;
  white-space: nowrap;
}

/* ---- Another year, after the last ---- */

.another {
  position: absolute;
  inset-block-start: 0;
  inset-inline-start: 0;
  display: grid;
  place-items: center;
  gap: var(--ot-s-half);
  inline-size: var(--ot-s-16);
  padding-block: var(--ot-s-2);
  border: 1px dashed var(--ot-border-strong);
  border-radius: var(--ot-r-sm);
  background: color-mix(in oklab, var(--ot-surface) 70%, transparent);
  font: inherit;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  line-height: var(--ot-lh-snug);
  color: var(--ot-text-muted);
  cursor: pointer;
  transform: translateX(calc(var(--ot-dir) * -1 * (var(--x) + var(--ot-s-5))));
  transition:
    transform var(--ot-d-slow) var(--ot-ease-drawer),
    border-color var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.another:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.another.is-landing {
  border-color: var(--ot-brand-600);
  background: var(--ot-brand-50);
  color: var(--ot-brand-700);
}

@media (hover: hover) and (pointer: fine) {
  .another:hover {
    border-color: var(--ot-brand-600);
    color: var(--ot-brand-700);
  }
}

@media (prefers-reduced-motion: reduce) {
  .lane,
  .year,
  .another {
    transition-duration: 0s;
  }
}
</style>
