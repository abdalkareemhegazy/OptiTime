<template>
  <ActForm v-slot="{ wrong }" :act="act" :problems="problems" :send="send" :units="units">
    <AppSegments v-model="to" :label="t(`${KEY}.to.label`)" :options="sides" />

    <AppPersonField
      v-if="to === 'own'"
      v-model="person"
      :error="wrong.person"
      :find="service.findPeople"
      :label="t(`${KEY}.person`)"
    />
    <div v-else class="ot-form__grid">
      <AppTextField
        v-model="name"
        :error="wrong.name"
        icon="bi bi-person"
        :label="t(`${KEY}.name`)"
        :maxlength="150"
      />
      <AppTextField
        v-model="contact"
        icon="bi bi-telephone"
        :label="t(`${KEY}.contact`)"
        ltr
        :maxlength="100"
        optional
      />
    </div>

    <DueField v-model="due" :error="wrong.due" :label="t(`${KEY}.dueOn`)" />
    <NoteField v-model="purpose" :label="t(`${KEY}.purpose`)" />
  </ActForm>
</template>

<script setup>
import { computed, ref, shallowRef } from 'vue'
import { useI18n } from 'vue-i18n'
import AppPersonField from '@/components/common/AppPersonField.vue'
import AppSegments from '@/components/common/AppSegments.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import { equipmentService as service } from '@/features/equipment/api/equipment.service'
import { useEquipment } from '@/features/equipment/model/composables/useEquipmentRegister'
import ActForm from '@/features/equipment/ui/components/acts/ActForm.vue'
import DueField from '@/features/equipment/ui/components/acts/DueField.vue'
import NoteField from '@/features/equipment/ui/components/acts/NoteField.vue'
import { addDays, toYmd } from '@/lib/clock'

/**
 * Units handed to somebody: one of the university, who is told of it and
 * reminded, or somebody from outside by their name; until a day, or until
 * they are asked for. Passed on by whoever has them (`transfer`), they go on
 * for what they were lent for, until the day that was said.
 */
const KEY = 'pages.equipment.acts.lend'
/** A week, unless another day is said. */
const DAYS = 7

const props = defineProps({
  units: { type: Array, required: true },
  /** @type {import('vue').PropType<'lend' | 'transfer'>} */
  act: { type: String, default: 'lend' },
})
const { t } = useI18n()
const { store } = useEquipment()

const to = ref('own')
const person = shallowRef(null)
const name = ref('')
const contact = ref('')
const until = before('due_on')
// Kept until asked for, or until a day still to come, they go on so.
const due = ref(until === null || until >= toYmd() ? until : addDays(toYmd(), DAYS))
const purpose = ref(before('purpose') ?? '')

/** What was said of them when they were lent, where it is the same of them all. */
function before(what) {
  if (props.act !== 'transfer') return undefined
  const [one, ...others] = new Set(props.units.map(({ loan }) => loan[what]))
  return others.length ? undefined : one
}

const sides = computed(() => [
  { value: 'own', label: t(`${KEY}.to.own`), icon: 'bi bi-person-badge' },
  { value: 'outside', label: t(`${KEY}.to.outside`), icon: 'bi bi-building' },
])

const problems = computed(() => ({
  ...personProblem(),
  ...(to.value === 'outside' && !name.value.trim() && { name: t(`${KEY}.nameNeeded`) }),
  ...dueProblem(),
}))
function personProblem() {
  if (to.value !== 'own') return null
  if (!person.value) return { person: t(`${KEY}.personNeeded`) }
  const theirs = props.units.every(({ loan }) => loan?.borrower_id === person.value.id)
  return theirs ? { person: t(`${KEY}.theirs`) } : null
}
function dueProblem() {
  if (due.value === '') return { due: t('pages.equipment.acts.due.needed') }
  return due.value && due.value < toYmd() ? { due: t('pages.equipment.acts.due.past') } : null
}

const send = (ids) =>
  store[props.act](ids, {
    ...(to.value === 'own'
      ? { borrower_id: person.value.id }
      : { borrower_name: name.value.trim(), borrower_contact: contact.value.trim() || null }),
    purpose: purpose.value.trim() || null,
    due_on: due.value,
  })
</script>
