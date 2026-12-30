<template>
  <ActForm v-slot="{ wrong }" act="purchase" :problems="problems" :send="send" :units="units">
    <p class="ot-about__hint">{{ t(`${KEY}.hint`) }}</p>
    <PurchaseFields
      :draft="draft"
      :errors="wrong"
      @set="(field, value) => (draft[field] = value)"
    />
    <p v-if="wrong.nothing" class="ot-field__error" role="alert">
      <i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>{{ wrong.nothing }}
    </p>
  </ActForm>
</template>

<script setup>
import { computed, reactive } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  purchaseBody,
  purchaseDraft,
  purchaseProblems,
} from '@/features/equipment/lib/equipmentDrafts'
import { useEquipment } from '@/features/equipment/model/composables/useEquipmentRegister'
import ActForm from '@/features/equipment/ui/components/acts/ActForm.vue'
import PurchaseFields from '@/features/equipment/ui/components/file/PurchaseFields.vue'

/** What was paid for several units together, and how long they last: only what is written here is changed. */
const KEY = 'pages.equipment.acts.purchase'

defineProps({ units: { type: Array, required: true } })
const { t } = useI18n()
const { store } = useEquipment()

const draft = reactive(purchaseDraft())
const changes = computed(() =>
  Object.fromEntries(Object.entries(purchaseBody(draft)).filter(([, value]) => value !== null)),
)
const problems = computed(() => {
  if (!Object.keys(changes.value).length) return { nothing: t(`${KEY}.nothing`) }
  return Object.fromEntries(
    Object.entries(purchaseProblems(draft))
      .filter(([, wrong]) => wrong)
      .map(([field, [key, values = {}]]) => [
        field,
        t(`pages.equipment.file.errors.${key}`, values),
      ]),
  )
})
const send = (ids) => store.changeMany(ids, changes.value)
</script>
