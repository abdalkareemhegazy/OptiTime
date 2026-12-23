<template>
  <table class="ot-table ot-reg">
    <thead>
      <tr>
        <th scope="col" class="is-code">{{ t(`${KEY}.facts.code`) }}</th>
        <th scope="col">{{ t(`${KEY}.facts.name`) }}</th>
        <th scope="col" class="is-rooms">{{ t(`${KEY}.facts.rooms`) }}</th>
        <th scope="col" class="is-seats is-more">{{ t(`${KEY}.facts.seats`) }}</th>
        <th scope="col" class="is-state">{{ t(`${KEY}.facts.state`) }}</th>
      </tr>
    </thead>
    <tbody v-for="group in groups" :key="group.key">
      <tr
        v-for="(view, index) in group.rows"
        :key="view.id"
        class="ot-reg__row"
        :class="{ 'is-open': openKey === keyOf(view), 'is-lead': !view.depth }"
        :data-row="view.id"
        :style="{ '--i': index, '--depth': view.depth }"
        @click="emit('open', keyOf(view))"
      >
        <td>
          <button
            type="button"
            class="ot-code"
            dir="ltr"
            :aria-label="t(`${KEY}.openDetails`, { name: `${view.code} ${view.name}` })"
          >
            {{ view.code }}
          </button>
        </td>
        <td class="name">
          <span class="ot-reg__title">
            <i v-if="!view.depth" :class="KIND_ICONS.campus" aria-hidden="true"></i>
            {{ view.name }}
          </span>
          <span class="ot-reg__under">{{ under(view) }}</span>
        </td>
        <td>
          {{ rooms(view) }}
          <span v-if="offline(view)" class="ot-reg__under">{{ offline(view) }}</span>
        </td>
        <td class="is-more">{{ seats(view) }}</td>
        <td><PlaceBadge :view="view" /></td>
      </tr>
    </tbody>
  </table>
</template>

<script setup>
import { keyOf } from '@/features/rooms/lib/placesRegister'
import { KIND_ICONS } from '@/features/rooms/lib/placeView'
import { usePlaceWords } from '@/features/rooms/model/composables/usePlaceWords'
import PlaceBadge from '@/features/rooms/ui/components/register/PlaceBadge.vue'

/**
 * The places as a table: each campus with its buildings under it, a step in.
 * A row pressed opens its details beside it, where a building's rooms are.
 */
const KEY = 'pages.roomsManagement'

defineProps({
  /** @type {Array<{ key: string, rows: any[] }>} */
  groups: { type: Array, required: true },
  openKey: { type: String, default: '' },
})
const emit = defineEmits(['open'])

const { t, under, rooms, seats, offline } = usePlaceWords()
</script>

<style scoped>
.is-code {
  inline-size: 112px;
}

.is-rooms {
  inline-size: 188px;
}

.is-seats {
  inline-size: 140px;
}

.is-state {
  inline-size: 168px;
}

/* A building a step in from its campus; the campus a step heavier, on a tinted line. */
.name {
  padding-inline-start: calc(var(--ot-s-3) + var(--depth) * var(--ot-s-5));
}

.is-lead:not(.is-open) {
  background: var(--ot-surface-2);
}

.is-lead .ot-reg__title {
  font-weight: 700;
}

.is-lead .ot-reg__title i {
  margin-inline-end: var(--ot-s-1);
  color: var(--ot-brand-500);
}

@container register (max-width: 760px) {
  .is-more {
    display: none;
  }
}
</style>
