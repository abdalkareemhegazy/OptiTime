<template>
  <AppButton
    :aria-label="t('pages.equipment.statementOf', { name: loan.name })"
    icon="bi bi-file-earmark-text"
    :loading="Boolean(busy)"
    size="small"
    @click="print"
  >
    {{ t('pages.equipment.statement') }}
  </AppButton>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import { heldBy, loanOfUnit } from '@/features/equipment/lib/custody'
import { useCustodyPapers } from '@/features/equipment/model/composables/useCustodyPapers'
import { useEquipment } from '@/features/equipment/model/composables/useEquipmentRegister'

/** Beside somebody's name: everything in their hands on a paper, whatever the list is narrowed to. */
const props = defineProps({
  /** One of their loans, for whose they are. */
  loan: { type: Object, required: true },
})

const { t } = useI18n()
const { units } = useEquipment()
const { busy, saveStatement } = useCustodyPapers()

const print = () =>
  saveStatement({ ...props.loan, loans: heldBy(units.value, props.loan).map(loanOfUnit) })
</script>
