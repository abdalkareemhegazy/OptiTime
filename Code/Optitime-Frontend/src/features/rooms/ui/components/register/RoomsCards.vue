<template>
  <section v-for="group in groups" :key="group.key">
    <h3 class="ot-cards__head" :style="{ '--tint': group.tint }">
      <span class="ot-reg__dot" aria-hidden="true"></span>
      <span class="ot-reg__heading">{{ heading(group) }}</span>
      <span class="ot-reg__tally">{{ counted(`${KEY}.shown.rooms`, group.size) }}</span>
    </h3>
    <ul class="ot-cards__list">
      <li v-for="(view, index) in group.rows" :key="view.id" :style="{ '--i': index }">
        <button
          type="button"
          class="ot-card"
          :class="{ 'is-open': openKey === keyOf(view) }"
          :data-row="view.id"
          @click="emit('open', keyOf(view))"
        >
          <span class="ot-card__top">
            <span class="ot-code" dir="ltr">{{ view.code }}</span>
            <span class="ot-card__name">{{ view.name }}</span>
          </span>
          <span class="ot-card__facts">
            <span>{{ under(view, group) }}</span>
            <span>{{ seats(view) }}</span>
            <span v-if="view.use">{{ week(view) }}</span>
          </span>
          <span class="ot-card__badges">
            <PlaceBadge :view="view" />
            <span v-for="lack in view.lacks" :key="lack" class="ot-badge is-danger is-plain">
              {{ t(`${KEY}.reasons.one.${lack}`) }}
            </span>
          </span>
        </button>
      </li>
      <li v-if="canCreate && group.place?.isOpen" class="ot-cards__more">
        <AppButton
          :aria-label="t(`${KEY}.newIn`, { name: group.place.name })"
          icon="bi bi-plus-lg"
          size="small"
          @click="emit('create', group.key)"
        >
          {{ t(`${KEY}.new.room`) }}
        </AppButton>
      </li>
    </ul>
  </section>
</template>

<script setup>
import AppButton from '@/components/common/AppButton.vue'
import { keyOf } from '@/features/rooms/lib/placesRegister'
import { useRoomWords } from '@/features/rooms/model/composables/useRoomWords'
import PlaceBadge from '@/features/rooms/ui/components/register/PlaceBadge.vue'

/** The rooms on a phone: a short card each under its building, the table's values in a sentence. */
const KEY = 'pages.roomsManagement'

defineProps({
  groups: { type: Array, required: true },
  openKey: { type: String, default: '' },
  canCreate: { type: Boolean, default: false },
})
const emit = defineEmits(['open', 'create'])

const { t, counted, heading, under, seats, week } = useRoomWords()
</script>
