<template>
  <span class="ot-badge" :class="look">
    {{ t(`pages.roomsManagement.badge.${view.kind}.${view.closedBy || view.state}`) }}
  </span>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { PLACE_LOOKS } from '@/features/rooms/lib/placeView'
import { ROOM_LOOKS } from '@/features/rooms/lib/roomView'

/** Whether a room is fit for the timetable, or a campus or building open and holding something; a closed room says why. */
const props = defineProps({ view: { type: Object, required: true } })
const { t } = useI18n()

const look = computed(
  () => (props.view.kind === 'room' ? ROOM_LOOKS : PLACE_LOOKS)[props.view.state],
)
</script>
