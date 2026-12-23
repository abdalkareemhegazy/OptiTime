<template>
  <AppLine
    :begin="row.letter ? '' : 'input'"
    :open="editor.line.codes === row.key"
    @toggle="editor.toggle('codes', row.key)"
  >
    <template #before>
      <AppTextField
        class="ot-line__box"
        :aria-label="t(`${PAGE}.cols.code`)"
        :error="errorOf('letter')"
        ltr
        :maxlength="3"
        :model-value="row.letter"
        :placeholder="t(`${PAGE}.cols.code`)"
        spellcheck="false"
        @update:model-value="set('letter', codeText($event))"
      />
    </template>

    <span class="ot-line__said">
      <b>{{ name }}</b>
      <small>{{ said }}</small>
    </span>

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
      <label v-for="meaning in MEANINGS" :key="meaning" class="ot-switch is-full">
        <AppToggleSwitch :model-value="row[meaning]" @update:model-value="set(meaning, $event)" />
        <span>
          <b>{{ t(`${PAGE}.meanings.${meaning}`) }}</b>
          <small>{{ t(`${KEY}.meaningHints.${meaning}`) }}</small>
        </span>
      </label>
      <AppTextField
        v-if="row.counts_in_gpa"
        :decimals="2"
        :error="errorOf('grade_points')"
        :label="t(`${PAGE}.cols.points`)"
        ltr
        :maxlength="4"
        :model-value="String(row.grade_points)"
        type="number"
        @update:model-value="set('grade_points', $event)"
      />
      <div class="ot-line__foot">
        <AppButton
          icon="bi bi-trash3"
          size="small"
          variant="danger"
          @click="editor.removeRow('codes', row.key)"
        >
          {{ t(`${KEY}.removeCode`) }}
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
import AppToggleSwitch from '@/components/common/AppToggleSwitch.vue'
import { MAX_WORDS, MEANINGS } from '@/features/grading/lib/schemeRules'
import { codeText, localText } from '@/lib/names'

/** One code on its line, with what it means for a student said under its name; opened, each of those is set. */
const PAGE = 'pages.gradingSchemes'
const KEY = `${PAGE}.file`
const WORDS = [
  { name: 'description_ar', label: 'meansAr', ltr: false },
  { name: 'description_en', label: 'meansEn', ltr: true },
]

const props = defineProps({
  editor: { type: Object, required: true },
  row: { type: Object, required: true },
  index: { type: Number, required: true },
})

const { t } = useI18n()
const set = (field, value) => props.editor.setRow('codes', props.row.key, field, value)
const errorOf = (field) => props.editor.errors[`codes.${props.index}.${field}`] ?? ''

const name = computed(
  () =>
    localText(props.row, 'description') ||
    t(`${KEY}.${props.row.letter ? 'meaningless' : 'newCode'}`),
)
const said = computed(() =>
  props.row.letter
    ? MEANINGS.map((meaning) =>
        t(`${KEY}.meaningSaid.${meaning}.${props.row[meaning] ? 'yes' : 'no'}`),
      ).join(' · ')
    : t(`${KEY}.codeHint`),
)
</script>
