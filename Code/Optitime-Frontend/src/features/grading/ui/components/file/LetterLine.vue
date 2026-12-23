<template>
  <AppLine
    class="letter"
    :begin="row.letter ? '' : 'input'"
    :open="editor.line.letters === row.key"
    :style="{ '--tone': made ? toneOf(made) : 'var(--ot-text-faint)' }"
    @focusin="editor.reach(row.key)"
    @focusout="left"
    @toggle="editor.toggle('letters', row.key)"
  >
    <template #before>
      <AppTextField
        class="ot-line__box"
        :aria-label="t(`${PAGE}.cols.letter`)"
        :error="errorOf('letter')"
        ltr
        :maxlength="3"
        :model-value="row.letter"
        :placeholder="t(`${PAGE}.cols.letter`)"
        spellcheck="false"
        @update:model-value="set('letter', codeText($event))"
      />
      <AppTextField
        class="ot-line__box"
        :aria-label="t(`${KEY}.fromOf`, { letter: isolateCode(row.letter || '?') })"
        :decimals="2"
        :error="errorOf('min_mark')"
        ltr
        :maxlength="5"
        :model-value="String(row.min_mark)"
        :placeholder="t(`${KEY}.from`)"
        type="number"
        @update:model-value="set('min_mark', $event)"
      />
    </template>

    <span class="ot-line__said">
      <b>{{ name }}</b>
      <small v-if="!made">{{ t(`${KEY}.letterHint`) }}</small>
      <small v-else>
        {{ t(`${KEY}.upTo`, { mark: number(made.to) }) }} ·
        <span :class="made.passes ? 'is-pass' : 'is-fail'">
          {{ t(`${PAGE}.${made.passes ? 'passes' : 'fails'}`) }}
        </span>
      </small>
    </span>

    <template #after>
      <AppTextField
        class="ot-line__box"
        :aria-label="t(`${KEY}.pointsOf`, { letter: isolateCode(row.letter || '?') })"
        :decimals="2"
        :error="errorOf('grade_points')"
        ltr
        :maxlength="4"
        :model-value="String(row.grade_points)"
        :placeholder="t(`${PAGE}.cols.points`)"
        type="number"
        @update:model-value="set('grade_points', $event)"
      />
    </template>

    <template #more>
      <AppTextField
        v-for="field in WORDS"
        :key="field.name"
        class="is-words"
        :error="errorOf(field.name)"
        :label="t(`${KEY}.${field.label}`)"
        :ltr="field.ltr"
        :maxlength="MAX_WORDS"
        :model-value="row[field.name]"
        optional
        @update:model-value="set(field.name, $event)"
      />
      <div class="ot-line__foot">
        <AppButton
          icon="bi bi-trash3"
          size="small"
          variant="danger"
          @click="editor.removeRow('letters', row.key)"
        >
          {{ t(`${KEY}.removeLetter`) }}
        </AppButton>
      </div>
    </template>
  </AppLine>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppLine from '@/components/common/AppLine.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import { MAX_WORDS, toneOf } from '@/features/grading/lib/schemeRules'
import { number } from '@/lib/formats'
import { codeText, localText } from '@/lib/names'
import { isolateCode } from '@/lib/semesters'

/** One letter on its line: itself, where it starts and what it is worth; opened, what it is called. */
const PAGE = 'pages.gradingSchemes'
const KEY = `${PAGE}.file`
const WORDS = [
  { name: 'description_ar', label: 'wordsAr', ltr: false },
  { name: 'description_en', label: 'wordsEn', ltr: true },
]

const props = defineProps({
  editor: { type: Object, required: true },
  row: { type: Object, required: true },
  index: { type: Number, required: true },
  /** The letter as the scale has it; none until it starts somewhere. */
  made: { type: Object, default: null },
})

const { t } = useI18n()
const set = (field, value) => props.editor.setRow('letters', props.row.key, field, value)
const errorOf = (field) => props.editor.errors[`letters.${props.index}.${field}`] ?? ''

const name = computed(
  () =>
    localText(props.row, 'description') ||
    t(`${KEY}.${props.row.letter ? 'wordless' : 'newLetter'}`),
)

function left(event) {
  if (!event.currentTarget.contains(event.relatedTarget)) props.editor.leave()
}
</script>

<style scoped>
/* The letter's own colour along the reading edge, as it is in the ruler. */
.letter::before {
  content: '';
  position: absolute;
  inset-block: var(--ot-s-2);
  inset-inline-start: 0;
  inline-size: var(--ot-rule);
  border-radius: var(--ot-r-pill);
  background: var(--tone);
  transition: background-color var(--ot-d-base) var(--ot-ease);
}

.is-pass {
  color: var(--ot-success);
}

.is-fail {
  color: var(--ot-danger);
}
</style>
