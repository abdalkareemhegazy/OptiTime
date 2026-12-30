<template>
  <AppSelectField v-model="model" :error="error" icon="bi bi-door-open" :label="label">
    <option value="">{{ storeName }}</option>
    <GroupedOptions :groups="choices" />
  </AppSelectField>
  <p v-if="foreign" class="ot-note is-warning is-full">
    <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
    {{ t(`${KEY}.foreign`, { name: localName(foreign) }) }}
  </p>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppSelectField from '@/components/common/AppSelectField.vue'
import GroupedOptions from '@/components/common/GroupedOptions.vue'
import { SHARED } from '@/features/equipment/lib/unitView'
import { useEquipment } from '@/features/equipment/model/composables/useEquipmentRegister'
import { useEquipmentWords } from '@/features/equipment/model/composables/useEquipmentWords'
import { groupOptions } from '@/lib/groupOptions'
import { localName } from '@/lib/names'

/**
 * Where equipment is to be: a room, under its building, or no room, which is
 * its owner's store. A room of another college than its owner's is said: it
 * may be meant.
 */
const KEY = 'pages.equipment.where'

const props = defineProps({
  label: { type: String, required: true },
  error: { type: String, default: '' },
  /** Whose it is, as ids of the colleges; what they all draw on is nobody's. */
  owners: { type: Array, required: true },
})
/** The room's id, or '' for the store. */
const model = defineModel({ type: String, required: true })

const { t, locale } = useI18n()
const { rooms, faculties } = useEquipment()
const { store, room: nameOf } = useEquipmentWords()

const facultyOf = (id) => faculties.value.find((faculty) => faculty.id === id) ?? null
/** One owner's store is called by its name; of several, each goes to its own. */
const storeName = computed(() =>
  props.owners.length > 1 ? t(`${KEY}.stores`) : store(facultyOf(props.owners[0])),
)
const choices = computed(() =>
  groupOptions(rooms.value, {
    value: (room) => room.id,
    label: nameOf,
    heading: (room) => localName(room.building),
    locale: locale.value,
    other: t('pages.equipment.noBuilding'),
  }),
)

const foreign = computed(() => {
  const of = rooms.value.find((room) => room.id === model.value)?.row.faculty_id
  const others = props.owners.some((owner) => owner !== SHARED && owner !== of)
  return of && others ? facultyOf(of) : null
})
</script>
