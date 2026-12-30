<template>
  <table class="ot-table ot-reg">
    <thead>
      <tr>
        <th scope="col" class="is-code">{{ t(`${KEY}.facts.code`) }}</th>
        <th scope="col">{{ t(`${KEY}.facts.room`) }}</th>
        <th scope="col" class="is-owner is-more">{{ t(`${KEY}.facts.owner`) }}</th>
        <th scope="col" class="is-seats">{{ t(`${KEY}.facts.seats`) }}</th>
        <th scope="col" class="is-week">{{ t(`${KEY}.facts.week`) }}</th>
        <th scope="col" class="is-state">{{ t(`${KEY}.facts.state`) }}</th>
      </tr>
    </thead>
    <tbody v-for="group in groups" :key="group.key">
      <tr class="ot-reg__group">
        <th colspan="6" scope="rowgroup" :style="{ '--tint': group.tint }">
          <div class="ot-reg__bar">
            <span class="ot-reg__dot" aria-hidden="true"></span>
            <span class="ot-reg__heading">{{ heading(group) }}</span>
            <span v-if="group.place" class="ot-reg__sub">
              <span dir="ltr">{{ group.place.code }}</span> · {{ group.place.aboveName }}
            </span>
            <span class="ot-reg__tally">
              {{ counted(`${KEY}.shown.rooms`, group.size) }} ·
              {{ counted(`${KEY}.seats`, group.seats) }}
            </span>
            <AppButton
              v-if="canCreate && group.place?.isOpen"
              :aria-label="t(`${KEY}.newIn`, { name: group.place.name })"
              icon="bi bi-plus-lg"
              size="small"
              @click="emit('create', group.key)"
            >
              {{ t(`${KEY}.new.room`) }}
            </AppButton>
          </div>
        </th>
      </tr>
      <tr
        v-for="(view, index) in group.rows"
        :key="view.id"
        class="ot-reg__row"
        :class="{ 'is-open': openKey === keyOf(view) }"
        :data-row="view.id"
        :style="{ '--i': index }"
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
        <td>
          <span class="ot-reg__title">{{ view.name }}</span>
          <span class="ot-reg__under">{{ under(view, group) }}</span>
        </td>
        <td class="is-more">{{ owner(view) }}</td>
        <td>
          {{ seats(view) }}
          <span class="ot-reg__under">{{ exam(view) }}</span>
        </td>
        <!-- Off the week, its state beside it says why. -->
        <td :class="{ 'ot-lack': view.use === 'full' }">
          <template v-if="view.use">
            {{ week(view) }}
            <span class="ot-reg__under">{{ left(view) }}</span>
          </template>
        </td>
        <td><PlaceBadge :view="view" /></td>
      </tr>
    </tbody>
  </table>
</template>

<script setup>
import AppButton from '@/components/common/AppButton.vue'
import { keyOf } from '@/features/rooms/lib/placesRegister'
import { useRoomWords } from '@/features/rooms/model/composables/useRoomWords'
import PlaceBadge from '@/features/rooms/ui/components/register/PlaceBadge.vue'

/**
 * The rooms as a table, under their buildings or all together: a building's
 * heading has the press for a new room in it, and a row pressed opens the
 * room beside the table.
 */
const KEY = 'pages.roomsManagement'

defineProps({
  /** @type {Array<{ key: string, place: any, tint: string, rows: any[], size: number, seats: number, across?: boolean }>} */
  groups: { type: Array, required: true },
  openKey: { type: String, default: '' },
  canCreate: { type: Boolean, default: false },
})
const emit = defineEmits(['open', 'create'])

const { t, counted, heading, under, owner, seats, exam, week, left } = useRoomWords()
</script>

<style scoped>
.is-code {
  inline-size: 112px;
}

.is-owner {
  inline-size: 200px;
}

.is-seats {
  inline-size: 128px;
}

.is-week {
  inline-size: 150px;
}

.is-state {
  inline-size: 168px;
}

/* Narrower: whose it is, which its details say anyway, leaves the table. */
@container register (max-width: 960px) {
  .is-more {
    display: none;
  }
}
</style>
