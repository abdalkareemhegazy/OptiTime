<template>
  <AppLine
    :begin="row.institution ? '' : 'input'"
    :open="editor.degreeLines.open === row.key"
    @toggle="editor.degreeLines.toggle(row.key)"
  >
    <template #before>
      <AppSelectField
        class="ot-line__box"
        :aria-label="t(`${PROFILE}.fields.level`)"
        :model-value="row.level"
        @update:model-value="set('level', $event)"
      >
        <option v-for="level in DEGREE_LEVELS" :key="level" :value="level">
          {{ t(`${PROFILE}.degrees.${level}`) }}
        </option>
      </AppSelectField>
    </template>

    <span class="ot-line__said">
      <b :class="{ 'is-wrong': wrong }">{{ name }}</b>
      <small>{{ said }}</small>
    </span>

    <template #more>
      <AppTextField
        :error="errorOf('institution')"
        icon="bi bi-bank"
        :label="t(`${KEY}.institution`)"
        :maxlength="DEGREE_TEXT"
        :model-value="row.institution"
        @update:model-value="set('institution', $event)"
      />
      <AppTextField
        :label="t('pages.teachers.facts.specialization')"
        :maxlength="DEGREE_TEXT"
        :model-value="row.field"
        optional
        @update:model-value="set('field', $event)"
      />
      <AppSelectField
        icon="bi bi-globe2"
        :label="t(`${KEY}.country`)"
        :model-value="row.country"
        @update:model-value="set('country', $event)"
      >
        <option value="">{{ t('pages.people.none') }}</option>
        <GroupedOptions :groups="countries" />
      </AppSelectField>
      <AppTextField
        :error="errorOf('year')"
        inputmode="numeric"
        :label="t(`${KEY}.year`)"
        ltr
        :maxlength="4"
        :model-value="String(row.year)"
        optional
        @update:model-value="set('year', $event)"
      />
      <div class="ot-line__foot">
        <AppButton
          icon="bi bi-trash3"
          size="small"
          variant="danger"
          @click="editor.degreeLines.remove(row.key)"
        >
          {{ t(`${KEY}.remove`) }}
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
import AppSelectField from '@/components/common/AppSelectField.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import GroupedOptions from '@/components/common/GroupedOptions.vue'
import { DEGREE_LEVELS, DEGREE_TEXT, degreeWords } from '@/features/instructors/lib/teacherDegrees'

/** One degree on its line: where it was given and in what, its country and year said under it; opened, each is written. */
const KEY = 'pages.teachers.file.degrees'
const PROFILE = 'pages.teachingProfile'

const props = defineProps({
  editor: { type: Object, required: true },
  row: { type: Object, required: true },
  index: { type: Number, required: true },
  countries: { type: Array, required: true },
})

const { t, locale } = useI18n()
const set = (field, value) => props.editor.degreeLines.set(props.row.key, field, value)
const errorOf = (field) => props.editor.errors[`degrees.${props.index}.${field}`] ?? ''
const wrong = computed(() => Boolean(errorOf('institution') || errorOf('year')))

const words = computed(() => degreeWords(props.row, locale.value, t('pages.people.comma')))
const name = computed(() => words.value.what || t(`${KEY}.newOne`))
const said = computed(() => words.value.where || t(`${KEY}.whereWhen`))
</script>

<style scoped>
.is-wrong {
  color: var(--ot-danger);
}
</style>
