<template>
  <div class="ot-form">
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.says.${pen}`, names) }}</h3>
        <p v-if="pen !== 'equals'" class="ot-form__hint">{{ t(`${KEY}.pens.hints.${pen}`) }}</p>
      </header>
      <p v-if="wrong" class="ot-note is-danger" role="alert">
        <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>{{ wrong }}
      </p>

      <PenPicker
        block
        :model-value="pen"
        @update:model-value="$event !== pen && board.say(tie, $event)"
      />

      <AppSelectField
        v-if="pen === 'needs'"
        :hint="t(`${KEY}.line.gradeHint`)"
        :label="t(`${KEY}.line.grade`)"
        :model-value="tie.grade"
        @update:model-value="board.grade(tie.key, $event)"
      >
        <option value="">{{ t(`${KEY}.line.anyGrade`) }}</option>
        <option v-for="letter in board.answer.letters" :key="letter" :value="letter">
          {{ t(`${KEY}.line.gradeUp`, { grade: isolateCode(letter) }) }}
        </option>
      </AppSelectField>

      <AppSelectField
        v-if="pen !== 'equals' && others.length"
        :hint="t(`${KEY}.line.standHint`)"
        :label="t(`${KEY}.line.stand`)"
        :model-value="standing"
        @update:model-value="stand"
      >
        <option value="">{{ t(`${KEY}.line.alone`) }}</option>
        <option v-for="group in others" :key="group.value" :value="group.value">
          {{ t(`${KEY}.line.or`, { courses: group.names }) }}
        </option>
      </AppSelectField>

      <AppSelectField
        v-if="pen === 'equals'"
        :label="t(`${KEY}.line.way`)"
        :model-value="way"
        @update:model-value="turn"
      >
        <option value="both">{{ t(`${KEY}.line.both`) }}</option>
        <option value="onward">{{ t(`${KEY}.line.counts`, names) }}</option>
        <option value="back">
          {{ t(`${KEY}.line.counts`, { from: names.to, to: names.from }) }}
        </option>
      </AppSelectField>

      <AppButton class="erase" icon="bi bi-trash3" variant="danger" @click="board.erase()">
        {{ t(`${KEY}.line.erase`) }}
      </AppButton>
    </section>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppSelectField from '@/components/common/AppSelectField.vue'
import { othersOf, penOf } from '@/features/requirements/lib/drawing'
import { saidOf } from '@/features/requirements/lib/drawingChanges'
import { useBoard } from '@/features/requirements/model/composables/useDrawingBoard'
import { useRequirementWords } from '@/features/requirements/model/composables/useRequirementWords'
import PenPicker from '@/features/requirements/ui/components/board/PenPicker.vue'
import { isolateCode } from '@/lib/semesters'

/** The card of a line: what it says, the grade it asks for, whether another will do in its place, and taking it out. */
const KEY = 'pages.requirements.board'

/** A requirement, or two courses that count for each other. */
const props = defineProps({ tie: { type: Object, required: true } })

const { t } = useI18n()
const board = useBoard()
const { boardKey } = useRequirementWords()

const pen = computed(() => penOf(props.tie))
const names = computed(() => ({
  from: board.nameOf(props.tie.from),
  to: board.nameOf(props.tie.to),
}))

const late = computed(() => {
  const [from, to] = [props.tie.from, props.tie.to].map((id) => board.drawing.courses.get(id).stage)
  return pen.value !== 'equals' && from !== null && to !== null && from > to
})
const wrong = computed(() => {
  const reason = board.refused[props.tie.key]
  if (reason) return t(`${KEY}.refused.${saidOf(reason)}`, names.value)
  return late.value ? t(boardKey('line.late'), names.value) : ''
})

/* ---- Beside the other requirements of its course ---- */

const others = computed(() =>
  (pen.value === 'equals' ? [] : othersOf(board.drawing, props.tie)).map((group) => ({
    value: String(group[0].group),
    line: group[0],
    names: group.map((line) => board.nameOf(line.from)).join(t('pages.requirements.or')),
  })),
)
const standing = computed(() =>
  others.value.some((group) => group.line.group === props.tie.group) ? String(props.tie.group) : '',
)
const stand = (value) =>
  board.stand(props.tie, others.value.find((group) => group.value === value)?.line)

/* ---- Which way a pair counts ---- */

const way = computed(() => (props.tie.both ? 'both' : 'onward'))
function turn(value) {
  const { key, from, to } = props.tie
  if (value === 'back') board.way(key, { both: false, from: to, to: from })
  else board.way(key, { both: value === 'both' })
}
</script>

<style scoped>
.erase {
  justify-self: start;
}
</style>
