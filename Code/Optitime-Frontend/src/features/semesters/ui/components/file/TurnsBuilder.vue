<template>
  <section class="ot-form__nest">
    <div class="ot-form__grid">
      <AppTextField
        :label="t(`${KEY}.start`)"
        :model-value="turns.generator.start"
        type="datetime-local"
        @update:model-value="turns.setGenerator('start', $event)"
      />
      <AppSelectField
        :label="t(`${KEY}.step`)"
        :model-value="String(turns.generator.stepHours)"
        @update:model-value="turns.setGenerator('stepHours', Number($event))"
      >
        <option v-for="hours in STEP_HOURS" :key="hours" :value="String(hours)">
          {{ gap(hours) }}
        </option>
      </AppSelectField>
    </div>
    <label class="ot-switch">
      <AppToggleSwitch
        :model-value="turns.generator.graduatesFirst"
        @update:model-value="turns.setGenerator('graduatesFirst', $event)"
      />
      <span
        ><b>{{ t(`${KEY}.graduatesFirst`) }}</b></span
      >
    </label>
    <AppTextField
      v-if="turns.generator.graduatesFirst"
      :label="t('pages.semestersManagement.turns.criteria.remaining')"
      :model-value="String(turns.generator.remainingHours)"
      type="number"
      @update:model-value="turns.setGenerator('remainingHours', $event)"
    />
    <label class="ot-switch">
      <AppToggleSwitch
        :model-value="turns.generator.everyoneElse"
        @update:model-value="turns.setGenerator('everyoneElse', $event)"
      />
      <span
        ><b>{{ t(`${KEY}.everyoneElse`) }}</b></span
      >
    </label>
    <p class="ot-note is-warning">
      <i class="bi bi-arrow-repeat" aria-hidden="true"></i>
      {{ counted(`${KEY}.replaces`, turns.generatedCount) }}
    </p>
    <div class="ot-form__actions">
      <AppButton variant="quiet" @click="turns.setGenerator('open', false)">
        {{ t('common.actions.cancel') }}
      </AppButton>
      <AppButton icon="bi bi-magic" variant="primary" @click="turns.build()">
        {{ t(`${KEY}.build`) }}
      </AppButton>
    </div>
  </section>
</template>

<script setup>
import AppButton from '@/components/common/AppButton.vue'
import AppSelectField from '@/components/common/AppSelectField.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import AppToggleSwitch from '@/components/common/AppToggleSwitch.vue'
import { STEP_HOURS } from '@/features/semesters/lib/priorityGroups'
import { useTermWords } from '@/features/semesters/model/composables/useTermWords'

/**
 * The usual turns built at once, written in place: the expected graduates
 * first, then each year from the highest down, so many hours apart. It
 * replaces the list under it, which is saved only with the file.
 */
const KEY = 'pages.semestersManagement.turns.generator'

defineProps({
  /** The reactive object usePriorityGroups returns. */
  turns: { type: Object, required: true },
})

const { t, counted } = useTermWords()

/** Hours under a day; whole days from a day on. */
const gap = (hours) =>
  hours < 24
    ? counted(`${KEY}.hours`, hours)
    : counted('pages.semestersManagement.days', hours / 24)
</script>
