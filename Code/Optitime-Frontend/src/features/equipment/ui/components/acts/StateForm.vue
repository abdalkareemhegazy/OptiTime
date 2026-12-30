<template>
  <ActForm v-slot="{ wrong }" act="state" :problems="problems" :send="send" :units="units">
    <AppChoiceCards v-model="status" :label="t(`${KEY}.label`)" :options="choices" />
    <p v-if="wrong.status" class="ot-field__error" role="alert">
      <i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>{{ wrong.status }}
    </p>
    <NoteField v-model="note" :most="500" />
  </ActForm>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppChoiceCards from '@/components/common/AppChoiceCards.vue'
import { SET_BY_HAND, STATE_ICONS, STATE_OF } from '@/features/equipment/lib/equipment'
import { useEquipment } from '@/features/equipment/model/composables/useEquipmentRegister'
import ActForm from '@/features/equipment/ui/components/acts/ActForm.vue'
import NoteField from '@/features/equipment/ui/components/acts/NoteField.vue'

/** Units found to work, to be broken or to be nowhere, as whoever looked at them says. */
const PAGE = 'pages.equipment'
const KEY = `${PAGE}.acts.state`

const props = defineProps({ units: { type: Array, required: true } })
const { t } = useI18n()
const { store } = useEquipment()

const isAll = (status) => props.units.every((unit) => unit.status === status)
/** What they are not all in already: one that works is most likely broken now, and the others work again. */
const status = ref(isAll('available') ? 'out_of_service' : 'available')
const note = ref('')

const choices = computed(() =>
  SET_BY_HAND.map((value) => ({
    value,
    icon: STATE_ICONS[STATE_OF[value]],
    label: t(`${PAGE}.statuses.${value}`),
    hint: t(`${KEY}.hints.${value}`),
  })),
)
const problems = computed(() => (isAll(status.value) ? { status: t(`${KEY}.same`) } : {}))
const send = (ids) => store.changeMany(ids, { status: status.value }, note.value.trim())
</script>
