<template>
  <ActForm act="restore" :send="send" :units="units">
    <p class="ot-about__hint">{{ t('pages.equipment.acts.restore.hint') }}</p>
    <NoteField v-model="note" :most="500" />
  </ActForm>
</template>

<script setup>
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useEquipment } from '@/features/equipment/model/composables/useEquipmentRegister'
import ActForm from '@/features/equipment/ui/components/acts/ActForm.vue'
import NoteField from '@/features/equipment/ui/components/acts/NoteField.vue'

/** Units back in service after all: in their store, and working. */
defineProps({ units: { type: Array, required: true } })
const { t } = useI18n()
const { store } = useEquipment()

const note = ref('')
const send = (ids) => store.changeMany(ids, { status: 'available' }, note.value.trim())
</script>
