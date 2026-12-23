<template>
  <RegisterGuide
    :base="`${KEY}.guide`"
    :eyebrow="t(`${KEY}.title`)"
    :steps="steps"
    :terms="can.room.view.value ? terms : []"
  />
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import RegisterGuide from '@/components/register/RegisterGuide.vue'
import { ROOM_LOOKS, ROOM_STATES } from '@/features/rooms/lib/roomView'
import { usePlaces } from '@/features/rooms/model/composables/usePlacesRegister'

/**
 * How the page works: its sides, reading the drawing and drawing on it,
 * adding a room or a place and one like another, the features, narrowing, a
 * building's rooms, and taking one out of service rather than deleting it;
 * then the four states a room is in. Somebody is told of what they may do.
 */
const KEY = 'pages.roomsManagement'
const STEPS = ['sides', 'plan', 'draw', 'add', 'features', 'find', 'building', 'close']
const OF_ROOMS = ['plan', 'features', 'building']
const OF_CHANGES = ['draw', 'add', 'close']

const { t } = useI18n()
const { can } = usePlaces()

const steps = computed(() => {
  const changes = ['campus', 'building', 'room'].some((kind) => can[kind].create.value)
  return STEPS.filter(
    (key) =>
      (can.room.view.value || !OF_ROOMS.includes(key)) && (changes || !OF_CHANGES.includes(key)),
  )
})
const terms = computed(() =>
  ROOM_STATES.map((key) => ({
    label: t(`${KEY}.states.rooms.${key}`),
    look: ROOM_LOOKS[key],
    text: t(`${KEY}.guide.terms.${key}`),
  })),
)
</script>
