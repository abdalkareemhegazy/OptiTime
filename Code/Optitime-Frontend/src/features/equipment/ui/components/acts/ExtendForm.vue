<template>
  <ActForm v-slot="{ wrong }" act="extend" :problems="problems" :send="send" :units="units">
    <DueField v-model="due" :error="wrong.due" :label="t(`${KEY}.extend.dueOn`)" />
  </ActForm>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useEquipment } from '@/features/equipment/model/composables/useEquipmentRegister'
import ActForm from '@/features/equipment/ui/components/acts/ActForm.vue'
import DueField from '@/features/equipment/ui/components/acts/DueField.vue'
import { addDays, toYmd } from '@/lib/clock'

/** Another day to bring back what is lent, a week on at first; or none, until it is asked for. */
const KEY = 'pages.equipment.acts'
const DAYS = 7

const props = defineProps({ units: { type: Array, required: true } })
const { t } = useI18n()
const { store } = useEquipment()

/** A week after the day it is due, when that is still to come; else a week from today. */
const due = ref(
  addDays([toYmd(), ...props.units.map((unit) => unit.loan.due_on ?? '')].sort().at(-1), DAYS),
)

const problems = computed(() => {
  if (due.value === '') return { due: t(`${KEY}.due.needed`) }
  if (due.value && due.value < toYmd()) return { due: t(`${KEY}.due.past`) }
  return props.units.every((unit) => unit.loan?.due_on === due.value)
    ? { due: t(`${KEY}.due.same`) }
    : {}
})
const send = (ids) => store.extend(ids, due.value)
</script>
