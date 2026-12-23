<template>
  <div class="letters">
    <div class="try">
      <AppTextField
        class="try__box"
        :decimals="2"
        icon="bi bi-pencil-square"
        :label="t(`${KEY}.try`)"
        ltr
        :maxlength="5"
        :model-value="written"
        type="number"
        @update:model-value="write"
      />
      <p class="try__said" role="status">
        <b class="try__letter" dir="ltr" :style="{ '--tone': toneOf(here) }">{{ here.letter }}</b>
        <span>{{ said }}</span>
      </p>
      <slot />
    </div>

    <ScaleBar
      :label="t(`${KEY}.try`)"
      :mark="mark"
      :pass-mark="scheme.pass_mark"
      :scale="scale"
      :value-text="`${here.letter}: ${said}`"
      @update:mark="write(String($event))"
    />

    <table class="ot-table letters__table">
      <thead>
        <tr>
          <th scope="col" class="is-letter">{{ t(`${KEY}.cols.letter`) }}</th>
          <th scope="col" class="is-marks">{{ t(`${KEY}.cols.marks`) }}</th>
          <th scope="col" class="is-points">{{ t(`${KEY}.cols.points`) }}</th>
          <th scope="col">{{ t(`${KEY}.cols.words`) }}</th>
          <th scope="col" class="is-result">{{ t(`${KEY}.cols.result`) }}</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="row in scale" :key="row.letter" :class="{ 'is-here': row === here }">
          <td>
            <b class="ot-line__mark letters__letter" dir="ltr" :style="{ '--tone': toneOf(row) }">
              {{ row.letter }}
            </b>
          </td>
          <td dir="ltr" class="is-marks">{{ marksOf(row) }}</td>
          <td dir="ltr" class="is-points">{{ points(row.grade_points) }}</td>
          <td>{{ localText(row, 'description') || '—' }}</td>
          <td class="is-result" :class="{ 'is-fail': !row.passes }">
            {{ t(`${KEY}.${row.passes ? 'passes' : 'fails'}`) }}
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppTextField from '@/components/common/AppTextField.vue'
import {
  letterAt,
  lettersOf,
  marksOf,
  points,
  scaleOf,
  toneOf,
} from '@/features/grading/lib/schemeRules'
import ScaleBar from '@/features/grading/ui/components/ScaleBar.vue'
import { localText } from '@/lib/names'

/**
 * A scheme's letters: the ruler from 0 to 100 with a mark to try on it,
 * written or dragged, and each letter with the marks that earn it, what it is
 * worth and whether it passes. The mark's letter lights in both. The slot is
 * the press that adds one.
 */
const KEY = 'pages.gradingSchemes'
/** A mark worth trying first: it passes, and not by much. */
const FIRST = '72'

const props = defineProps({ scheme: { type: Object, required: true } })

const { t } = useI18n()

const scale = computed(() => scaleOf(lettersOf(props.scheme), props.scheme.pass_mark))

const written = ref(FIRST)
const mark = computed(() => Math.min(100, Number(written.value) || 0))
/** No mark is over a hundred. */
const write = (value) => (written.value = Number(value) > 100 ? '100' : value)

const here = computed(() => letterAt(scale.value, mark.value) ?? scale.value.at(-1))
const said = computed(() =>
  t(`${KEY}.trySaid`, {
    points: points(here.value.grade_points),
    result: t(`${KEY}.${here.value.passes ? 'passes' : 'fails'}`),
  }),
)
</script>

<style scoped>
.letters {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--ot-s-5);
}

.try {
  display: flex;
  flex-wrap: wrap;
  align-items: end;
  gap: var(--ot-s-3) var(--ot-s-5);
}

.try__box {
  inline-size: 200px;
}

.try__said {
  display: flex;
  align-items: center;
  gap: var(--ot-s-3);
  min-block-size: var(--ot-control);
  margin: 0;
  margin-inline-end: auto;
  font-weight: 600;
}

.try__letter {
  display: grid;
  place-items: center;
  min-inline-size: var(--ot-control);
  block-size: var(--ot-control);
  border-radius: var(--ot-r-sm);
  background: var(--tone);
  font: 700 var(--ot-t-md) / 1 var(--ot-font-en);
  color: var(--ot-on-brand);
  transition: background-color var(--ot-d-base) var(--ot-ease);
}

/* ---- Each letter ---- */

.letters__table {
  overflow: clip;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
}

.letters__table th {
  position: static;
}

.letters__letter {
  inline-size: var(--ot-s-10);
  font: 700 var(--ot-t-sm) / 1 var(--ot-font-en);
}

.is-letter {
  inline-size: 12%;
}

.is-marks {
  inline-size: 22%;
}

.is-points {
  inline-size: 16%;
}

.is-result {
  inline-size: 18%;
}

td.is-marks,
td.is-points {
  font-weight: 600;
  text-align: start;
  white-space: nowrap;
}

html[dir='rtl'] td:is(.is-marks, .is-points) {
  text-align: right;
}

td.is-result {
  color: var(--ot-success);
}

td.is-fail {
  color: var(--ot-danger);
}

tr.is-here > td {
  background: var(--ot-brand-50);
}

tr.is-here > td:first-child {
  box-shadow: inset calc(var(--ot-dir) * -1 * var(--ot-rule)) 0 0 var(--ot-brand-600);
}

@container register (max-width: 560px) {
  .letters__table :is(th, td) {
    padding-inline: var(--ot-s-2);
  }

  .is-marks {
    inline-size: 30%;
  }
}

/* The narrowest phones: what the letters are called keeps its words together. */
@container register (max-width: 340px) {
  .letters__table :is(th, td) {
    padding-inline: var(--ot-s-1);
  }

  .letters__table :is(th, td):first-child {
    padding-inline-start: var(--ot-s-2);
  }
}
</style>
