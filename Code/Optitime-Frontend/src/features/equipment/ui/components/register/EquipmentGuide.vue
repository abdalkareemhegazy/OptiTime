<template>
  <RegisterGuide
    :base="`${KEY}.guide`"
    :eyebrow="t(`${KEY}.title`)"
    :steps="steps"
    :terms="terms"
  />
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import RegisterGuide from '@/components/register/RegisterGuide.vue'
import { STATUSES, STATUS_LOOKS } from '@/features/equipment/lib/equipment'
import { useEquipment } from '@/features/equipment/model/composables/useEquipmentRegister'

/**
 * How the page works: its four sides, adding units, what is done to several
 * at once, the drawing, lending, the documents, labels, the stock-take, and
 * leaving service rather than being deleted; then the states a unit is in.
 * Somebody is told of what they may do.
 */
const KEY = 'pages.equipment'
const STEPS = {
  sides: null,
  find: null,
  add: 'create',
  many: 'update',
  plan: null,
  lend: 'lend',
  files: 'update',
  labels: null,
  count: 'count',
  retire: 'update',
}

const { t } = useI18n()
const { can } = useEquipment()

const steps = computed(() =>
  Object.keys(STEPS).filter((key) => !STEPS[key] || can[STEPS[key]].value),
)
const terms = computed(() =>
  STATUSES.map((status) => ({
    label: t(`${KEY}.statuses.${status}`),
    look: STATUS_LOOKS[status],
    text: t(`${KEY}.guide.terms.${status}`),
  })),
)
</script>
