<template>
  <AppAskDialog
    :advice="blocked ? t(`${KEY}.noTargets`) : ''"
    :blocked="blocked"
    :busy="actions.removing.value"
    :cancel-label="t(`common.actions.${blocked ? 'close' : 'cancel'}`)"
    :code="asked?.code ?? ''"
    :confirm-disabled="moving && !actions.moveTo.value"
    :confirm-label="t(`${KEY}.${moving ? 'moveConfirm' : 'confirm'}`)"
    :error="actions.refusal.value"
    :facts="facts"
    :name="asked?.name ?? ''"
    :open="Boolean(asked)"
    :text="t(`${KEY}.${moving ? 'moveText' : 'text'}`)"
    thing-icon="bi bi-bookmark-star"
    :title="t(`${KEY}.${moving ? 'moveTitle' : 'title'}`)"
    @cancel="actions.cancel()"
    @confirm="actions.confirm()"
  >
    <AppSelectField
      v-if="moving && !blocked"
      :hint="t(`${KEY}.moveHint`)"
      icon="bi bi-arrow-left-right"
      :label="t(`${KEY}.moveLabel`)"
      :model-value="actions.moveTo.value"
      @update:model-value="actions.choose($event)"
    >
      <option value="">{{ t(`${KEY}.movePlaceholder`) }}</option>
      <option v-for="one in actions.targets.value" :key="one.id" :value="one.id">
        {{ one.name }}
      </option>
    </AppSelectField>
  </AppAskDialog>
</template>

<script setup>
import { computed } from 'vue'
import AppAskDialog from '@/components/common/AppAskDialog.vue'
import AppSelectField from '@/components/common/AppSelectField.vue'
import { useSpecialityWords } from '@/features/specialities/model/composables/useSpecialityWords'

/**
 * Before a speciality is deleted: with nobody under it, that nothing else
 * goes with it; with teachers under it, what they carry and where they move
 * to first; with nowhere for them to go, that one must be offered first.
 */
const KEY = 'pages.specialities.ask'

const props = defineProps({
  /** What useSpecialityActions returns. */
  actions: { type: Object, required: true },
})

const words = useSpecialityWords()
const { t } = words

const asked = computed(() => props.actions.asked.value)
const moving = computed(() => Boolean(asked.value?.teachers))
const blocked = computed(() => moving.value && !props.actions.targets.value.length)
const facts = computed(() =>
  moving.value
    ? [
        {
          icon: 'bi bi-person-video3',
          label: t(`${KEY}.teachers`),
          value: words.teachers(asked.value),
        },
        {
          icon: 'bi bi-collection',
          label: t(`${KEY}.sections`),
          value: words.sections(asked.value),
        },
        {
          icon: 'bi bi-calendar3',
          label: t(`${KEY}.lectures`),
          value: words.lectures(asked.value),
        },
      ]
    : [],
)
</script>
