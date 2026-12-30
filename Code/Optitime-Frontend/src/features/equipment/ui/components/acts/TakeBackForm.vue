<template>
  <ActForm act="takeBack" :ends="condition === 'missing' ? 'lost' : ''" :send="send" :units="units">
    <AppChoiceCards v-model="condition" :label="t(`${KEY}.condition`)" :options="conditions" />
    <NoteField v-model="note" :label="t(`${KEY}.note`)" />
  </ActForm>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppChoiceCards from '@/components/common/AppChoiceCards.vue'
import { RETURNED_AS } from '@/features/equipment/lib/unitActs'
import { useEquipment } from '@/features/equipment/model/composables/useEquipmentRegister'
import ActForm from '@/features/equipment/ui/components/acts/ActForm.vue'
import NoteField from '@/features/equipment/ui/components/acts/NoteField.vue'

/** What was lent comes back, in good order or broken; or does not, and is missing from then on. */
const KEY = 'pages.equipment.acts.takeBack'
const ICONS = {
  available: 'bi bi-check2-circle',
  out_of_service: 'bi bi-tools',
  missing: 'bi bi-question-circle',
}

defineProps({ units: { type: Array, required: true } })
const { t } = useI18n()
const { store } = useEquipment()

const condition = ref(RETURNED_AS[0])
const note = ref('')
const conditions = computed(() =>
  RETURNED_AS.map((value) => ({
    value,
    icon: ICONS[value],
    label: t(`${KEY}.as.${value}`),
    hint: t(`${KEY}.hints.${value}`),
  })),
)
const send = (ids) =>
  store.takeBack(ids, { condition: condition.value, note: note.value.trim() || null })
</script>
