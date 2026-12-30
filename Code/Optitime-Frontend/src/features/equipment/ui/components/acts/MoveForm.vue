<template>
  <ActForm v-slot="{ wrong }" act="move" :problems="problems" :send="send" :units="units">
    <div class="ot-form__grid">
      <PlaceField v-model="room" :error="wrong.room" :label="t(`${KEY}.to`)" :owners="owners" />
      <NoteField v-model="note" :most="500" />
    </div>
  </ActForm>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useEquipment } from '@/features/equipment/model/composables/useEquipmentRegister'
import ActForm from '@/features/equipment/ui/components/acts/ActForm.vue'
import NoteField from '@/features/equipment/ui/components/acts/NoteField.vue'
import PlaceField from '@/features/equipment/ui/components/PlaceField.vue'

/** Units put in another room, or back in their owner's store, and why if it is worth keeping. */
const KEY = 'pages.equipment.acts.move'

const props = defineProps({ units: { type: Array, required: true } })
const { t } = useI18n()
const { store } = useEquipment()

const owners = computed(() => [...new Set(props.units.map((unit) => unit.kind.owner))])
const isIn = (id) => props.units.every((unit) => (unit.room?.id ?? '') === id)
/** Where they all are now, until another is chosen. */
const room = ref(isIn(props.units[0].room?.id ?? '') ? (props.units[0].room?.id ?? '') : '')
const note = ref('')

const problems = computed(() => (isIn(room.value) ? { room: t(`${KEY}.same`) } : {}))
const send = (ids) => store.changeMany(ids, { room_id: room.value || null }, note.value.trim())
</script>
