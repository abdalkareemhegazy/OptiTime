<template>
  <section v-for="group in groups" :key="group.key">
    <ul class="ot-cards__list">
      <li
        v-for="(view, index) in group.rows"
        :key="view.id"
        :class="{ 'is-lead': !view.depth }"
        :style="{ '--i': index, '--depth': view.depth }"
      >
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
            <span>{{ under(view) }}</span>
            <span>{{ rooms(view) }}</span>
          </span>
          <span class="ot-card__badges">
            <PlaceBadge :view="view" />
            <span v-for="lack in view.lacks" :key="lack" class="ot-badge is-danger is-plain">
              {{ t(`${KEY}.reasons.one.${lack}`) }}
            </span>
          </span>
        </button>
      </li>
    </ul>
  </section>
</template>

<script setup>
import { keyOf } from '@/features/rooms/lib/placesRegister'
import { usePlaceWords } from '@/features/rooms/model/composables/usePlaceWords'
import PlaceBadge from '@/features/rooms/ui/components/register/PlaceBadge.vue'

/** The places on a phone: a short card each, a building a step in from its campus. */
const KEY = 'pages.roomsManagement'

defineProps({
  groups: { type: Array, required: true },
  openKey: { type: String, default: '' },
})
const emit = defineEmits(['open'])

const { t, under, rooms } = usePlaceWords()
</script>

<style scoped>
li {
  padding-inline-start: calc(var(--depth) * var(--ot-s-4));
}

.is-lead .ot-card {
  box-shadow: inset calc(var(--ot-dir) * -1 * var(--ot-rule)) 0 0 var(--ot-brand-500);
}
</style>
