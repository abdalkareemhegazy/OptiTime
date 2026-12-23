<template>
  <AppButton
    v-if="sides.includes('plan') && !onPlan(view)"
    class="ot-facts__press"
    icon="bi bi-map"
    size="small"
    variant="ghost"
    @click="showOnPlan(view)"
  >
    {{ t(`pages.roomsManagement.details.onPlan.${view.kind}`) }}
  </AppButton>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import { usePlaces } from '@/features/rooms/model/composables/usePlacesRegister'

/** From the details of one to where it stands on the drawing, unless the drawing shows it already. */
defineProps({ view: { type: Object, required: true } })

const { t } = useI18n()
const { sides, onPlan, showOnPlan } = usePlaces()
</script>
