<template>
  <div class="ot-form">
    <section v-if="board.left" class="ot-form__group">
      <p class="ot-note is-seal">
        <i class="bi bi-clock-history" aria-hidden="true"></i>
        {{ t(`${KEY}.left.said`, { when: relativeTime(board.left.at, locale) }) }}
      </p>
      <div class="left">
        <AppButton icon="bi bi-pencil" variant="primary" @click="board.goOn()">
          {{ t(`${KEY}.left.goOn`) }}
        </AppButton>
        <AppButton variant="quiet" @click="board.letLeftGo()">
          {{ t(`${KEY}.left.letGo`) }}
        </AppButton>
      </div>
    </section>
    <p v-if="board.said" class="ot-note is-success" role="status">
      <i class="bi bi-check2-circle" aria-hidden="true"></i>{{ board.said }}
    </p>

    <section v-if="unfinished.length" class="ot-form__group">
      <p class="ot-note is-seal">
        <i class="bi bi-pencil-square" aria-hidden="true"></i>
        {{ counted(`${KEY}.unfinished`, unfinished.length) }}
      </p>
      <div class="left">
        <AppButton icon="bi bi-pencil" @click="board.choose(unfinished[0])">
          {{ t(`${KEY}.finish`) }}
        </AppButton>
      </div>
    </section>

    <section v-if="board.loose.length" class="ot-form__group">
      <p class="ot-note is-seal">
        <i class="bi bi-bezier2" aria-hidden="true"></i>
        {{ counted(`${KEY}.loose`, board.loose.length) }}
      </p>
      <div class="left">
        <AppButton icon="bi bi-eye" @click="board.choose(board.loose[0].id)">
          {{ t(`${KEY}.looseShow`) }}
        </AppButton>
      </div>
    </section>

    <section v-if="!board.drawing.courses.size" class="ot-form__group">
      <h3 class="ot-form__title">{{ t(`${KEY}.start.title`) }}</h3>
      <AppChoiceCards
        v-model="way"
        :label="t(`${KEY}.start.title`)"
        :options="
          WAYS.map((one) => ({
            ...one,
            label: t(boardKey(`ways.${one.value}`)),
            hint: t(boardKey(`start.${one.value}`)),
          }))
        "
      />
      <AppButton
        v-if="canAdd"
        block
        icon="bi bi-clipboard-plus"
        @click="board.askFor(null, { list: true })"
      >
        {{ t(`${KEY}.start.paste`) }}
      </AppButton>
    </section>

    <section v-else class="ot-form__group">
      <AppTextField
        v-model="q"
        :aria-label="t(`${KEY}.find`)"
        icon="bi bi-search"
        :placeholder="t(`${KEY}.find`)"
        @keydown.enter="found[0] && board.choose(found[0].id)"
      />
      <ul v-if="found.length" class="ot-lines">
        <li v-for="one in found" :key="one.id">
          <CourseRow :course="one" :note="one.note" @click="board.choose(one.id)" />
        </li>
      </ul>
      <p v-else-if="q.trim()" class="ot-paper__sub">{{ t(`${KEY}.add.none`) }}</p>
    </section>

    <section v-if="board.changes.length" class="ot-form__group">
      <h3 class="ot-form__title">{{ t(`${KEY}.changes.title`) }}</h3>
      <TransitionGroup tag="ul" name="ot-list" class="ot-lines">
        <li v-for="change in board.changes" :key="`${change.what} ${change.key}`">
          <button
            type="button"
            class="change"
            :disabled="change.what === 'erased'"
            @click="board.choose(change.key)"
          >
            <i :class="ICONS[change.what]" aria-hidden="true"></i>
            <span>{{ saidOf(change) }}</span>
          </button>
        </li>
      </TransitionGroup>
    </section>

    <section class="ot-form__group">
      <h3 class="ot-form__title">{{ t(`${KEY}.guide.title`) }}</h3>
      <ol class="guide">
        <li v-for="step in steps" :key="step">{{ t(boardKey(`guide.${step}`)) }}</li>
      </ol>
    </section>
  </div>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppChoiceCards from '@/components/common/AppChoiceCards.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import { penOf } from '@/features/requirements/lib/drawing'
import { rowOf } from '@/features/requirements/lib/picking'
import { useBoard } from '@/features/requirements/model/composables/useDrawingBoard'
import { useRequirementWords } from '@/features/requirements/model/composables/useRequirementWords'
import CourseRow from '@/features/requirements/ui/components/course/CourseRow.vue'
import { foundBy } from '@/lib/narrowing'
import { relativeTime } from '@/lib/relativeTime'
import { useMouse } from '@/lib/useMedia'

/**
 * Beside the board with nothing chosen on it: a drawing that was left, to go
 * on with; how to begin, or a course to be found on the board; what has been
 * changed and is not saved; and how it is drawn on.
 */
const KEY = 'pages.requirements.board'
const ICONS = {
  added: 'bi bi-plus-circle',
  moved: 'bi bi-arrow-left-right',
  drawn: 'bi bi-pencil',
  changed: 'bi bi-sliders2',
  erased: 'bi bi-eraser',
}

defineProps({
  /** Whether the person may make new courses. */
  canAdd: { type: Boolean, default: false },
})

const { t, locale } = useI18n()
const board = useBoard()
const { yearOf, stageOf, counted, boardKey } = useRequirementWords()
/** The courses added that lack something. */
const unfinished = computed(() => Object.keys(board.unfinished))
/** A course is carried by a mouse; a finger scrolls the board, and changes its year on its card. */
const mouse = useMouse()
const steps = computed(() => [
  'pen',
  'drag',
  'open',
  'line',
  ...(mouse.value ? [board.free ? 'put' : 'carry'] : []),
  ...(board.free ? ['addFree', 'share'] : ['add', 'year']),
])

/* ---- How to begin ---- */

const WAYS = [
  { value: 'years', icon: 'bi bi-layout-three-columns' },
  { value: 'free', icon: 'bi bi-vector-pen' },
]
const way = computed({
  get: () => (board.free ? 'free' : 'years'),
  set: (value) => (board.free = value === 'free'),
})

/* ---- A course found on the board ---- */

const MOST = 8
const q = ref('')
const found = computed(() => {
  if (!q.value.trim()) return []
  const rows = [...board.drawing.courses.values()].map((course) => rowOf(course))
  return foundBy(q.value, rows)
    .slice(0, MOST)
    .map((row) => ({ ...row, name: board.nameOf(row.id), note: yearOf(row.level) }))
})

/* ---- What was done ---- */

function saidOf({ what, id, tie, stage, group }) {
  if (!tie) {
    return t(`${KEY}.changes.${what}`, {
      course: board.nameOf(id),
      year: stageOf(stage ?? null),
      group: board.groupName?.(group) ?? '',
    })
  }
  const names = { from: board.nameOf(tie.from), to: board.nameOf(tie.to) }
  const line = t(`${KEY}.says.${penOf(tie)}`, names)
  return what === 'drawn' ? line : t(`${KEY}.changes.${what}`, { line })
}
</script>

<style scoped>
.change {
  display: flex;
  align-items: baseline;
  gap: var(--ot-s-2);
  inline-size: 100%;
  padding: var(--ot-s-2) var(--ot-s-3);
  border: 0;
  background: none;
  font: inherit;
  font-size: var(--ot-t-sm);
  line-height: var(--ot-lh-snug);
  color: inherit;
  text-align: start;
}

.change i {
  color: var(--ot-brand-500);
}

.change:not(:disabled) {
  cursor: pointer;
}

.change:focus-visible {
  outline: none;
  box-shadow: inset var(--ot-ring);
}

.left {
  display: flex;
  flex-wrap: wrap;
  gap: var(--ot-s-2);
}

.guide {
  display: grid;
  gap: var(--ot-s-3);
  margin: 0;
  padding: 0;
  list-style: none;
  counter-reset: step;
}

.guide li {
  display: grid;
  grid-template-columns: var(--ot-s-6) minmax(0, 1fr);
  gap: var(--ot-s-2);
  font-size: var(--ot-t-sm);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
  counter-increment: step;
}

.guide li::before {
  content: counter(step);
  display: grid;
  place-items: center;
  inline-size: var(--ot-s-6);
  block-size: var(--ot-s-6);
  border-radius: 50%;
  background: var(--ot-brand-50);
  font: 700 var(--ot-t-xs) / 1 var(--ot-font-en);
  color: var(--ot-brand-700);
}

@media (hover: hover) and (pointer: fine) {
  .change:hover:not(:disabled) {
    background: var(--ot-surface-2);
  }
}
</style>
