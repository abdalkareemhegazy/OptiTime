<template>
  <ActForm v-slot="{ wrong }" act="retire" :problems="problems" :send="send" :units="units">
    <p class="ot-about__hint">{{ t(`${KEY}.hint`) }}</p>
    <div class="ot-form__grid">
      <AppSelectField
        v-model="reason"
        :error="wrong.reason"
        icon="bi bi-archive"
        :label="t(`${KEY}.reason`)"
      >
        <option disabled value="">{{ t(`${KEY}.choose`) }}</option>
        <option v-for="value in RETIRED_REASONS" :key="value" :value="value">
          {{ t(`pages.equipment.retired.${value}`) }}
        </option>
      </AppSelectField>
      <NoteField v-model="note" :most="500" />
    </div>
  </ActForm>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppSelectField from '@/components/common/AppSelectField.vue'
import { RETIRED_REASONS } from '@/features/equipment/lib/equipment'
import { useEquipment } from '@/features/equipment/model/composables/useEquipmentRegister'
import ActForm from '@/features/equipment/ui/components/acts/ActForm.vue'
import NoteField from '@/features/equipment/ui/components/acts/NoteField.vue'

/** Units leaving service, with why: out of their rooms, and on record only from then on. */
const KEY = 'pages.equipment.acts.retire'

defineProps({ units: { type: Array, required: true } })
const { t } = useI18n()
const { store } = useEquipment()

const reason = ref('')
const note = ref('')
const problems = computed(() => (reason.value ? {} : { reason: t(`${KEY}.needed`) }))
const send = (ids) =>
  store.changeMany(ids, { status: 'retired', retired_reason: reason.value }, note.value.trim())
</script>
