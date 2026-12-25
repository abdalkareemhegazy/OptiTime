<template>
  <div class="ot-form">
    <p v-if="editor.locked" class="ot-note">
      <i class="bi bi-lock" aria-hidden="true"></i>{{ t(`${KEY}.locked`) }}
    </p>

    <!-- Whose it is -->
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.groups.whose`) }}</h3>
        <p class="ot-form__hint">{{ t(`${KEY}.groups.whoseHint`) }}</p>
      </header>
      <AppSelectField
        :disabled="editor.mode === 'edit'"
        :error="editor.errors.program_id"
        icon="bi bi-mortarboard"
        :label="t(`${KEY}.program`)"
        :model-value="editor.draft.program_id"
        @update:model-value="editor.setField('program_id', $event)"
      >
        <option value="">{{ t(`${KEY}.chooseProgram`) }}</option>
        <GroupedOptions :groups="programs" />
      </AppSelectField>
      <AppTextField
        :disabled="editor.locked"
        :error="editor.errors.effective_from_year"
        :hint="t(`${KEY}.yearHint`)"
        icon="bi bi-calendar3"
        inputmode="numeric"
        :label="t(`${KEY}.year`)"
        ltr
        :maxlength="4"
        :model-value="String(editor.draft.effective_from_year)"
        @update:model-value="editor.setField('effective_from_year', $event)"
      />
    </section>

    <!-- What it starts from -->
    <section v-if="editor.mode === 'create' && editor.draft.program_id" class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.groups.start`) }}</h3>
      </header>
      <AppChoiceCards
        :label="t(`${KEY}.groups.start`)"
        :model-value="editor.draft.start"
        :options="starts"
        @update:model-value="editor.setField('start', $event)"
      />
      <AppSelectField
        v-if="editor.draft.start === 'copy'"
        :error="editor.errors.from"
        icon="bi bi-copy"
        :label="t(`${KEY}.from`)"
        :model-value="editor.draft.from"
        @update:model-value="editor.setField('from', $event)"
      >
        <option v-for="plan in editor.theirs" :key="plan.id" :value="plan.id">
          {{
            t(`${KEY}.fromPlan`, {
              code: plan.code,
              state: t(`pages.plans.states.${plan.status}`),
              year: plan.effective_from_year,
            })
          }}
        </option>
      </AppSelectField>
    </section>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppChoiceCards from '@/components/common/AppChoiceCards.vue'
import AppSelectField from '@/components/common/AppSelectField.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import GroupedOptions from '@/components/common/GroupedOptions.vue'
import { usePlansStore } from '@/features/plans/model/stores/plans.store'
import { localName } from '@/lib/names'

/** Whom a plan is for: its programme and the year of admission it starts at; and, new, what it starts from. */
const KEY = 'pages.plans.file'

const props = defineProps({ editor: { type: Object, required: true } })

const { t } = useI18n()
const store = usePlansStore()

/** The programmes under their colleges. */
const programs = computed(() =>
  store.faculties
    .map((faculty) => {
      const departments = new Set(faculty.departments.map((one) => one.id))
      return {
        label: localName(faculty),
        options: store.programs
          .filter((one) => departments.has(one.department_id))
          .map((one) => ({ value: one.id, label: `${one.code} · ${localName(one)}` })),
      }
    })
    .filter((group) => group.options.length),
)

const starts = computed(() =>
  [
    props.editor.theirs.length && {
      value: 'copy',
      icon: 'bi bi-copy',
      label: t(`${KEY}.starts.copy`),
      hint: t(`${KEY}.starts.copyHint`),
    },
    {
      value: 'standard',
      icon: 'bi bi-collection',
      label: t(`${KEY}.starts.standard`),
      hint: t(`${KEY}.starts.standardHint`),
    },
  ].filter(Boolean),
)
</script>
