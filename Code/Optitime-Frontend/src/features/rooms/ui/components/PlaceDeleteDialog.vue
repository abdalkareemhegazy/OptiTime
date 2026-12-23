<template>
  <AppAskDialog
    :open="Boolean(desk.pending.value)"
    :blocked="blocked"
    :icon="blocked ? KIND_ICONS[kind] : 'bi bi-trash3'"
    :title="t(`${KEY}.${blocked ? 'blockedTitle' : 'title'}.${kind}`)"
    :name="kept?.name"
    :code="kept?.code"
    :text="t(`${KEY}.${blocked ? 'blockedText' : 'text'}.${kind}`)"
    :facts="facts"
    :note="note"
    :advice="closable ? t(`${KEY}.advice.${kind}`) : ''"
    :busy="Boolean(desk.busy.value)"
    :error="desk.deleteError.value"
    :cancel-label="t(`common.actions.${blocked ? 'close' : 'cancel'}`)"
    :confirm-label="t(`${KEY}.confirm`)"
    @cancel="desk.cancelDelete"
    @confirm="desk.confirmDelete"
  >
    <template v-if="closable" #instead>
      <AppButton
        icon="bi bi-slash-circle"
        :loading="Boolean(desk.busy.value)"
        variant="primary"
        @click="desk.closeInstead"
      >
        {{ t(`${KEY}.instead.${kind}`) }}
      </AppButton>
    </template>
  </AppAskDialog>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppAskDialog from '@/components/common/AppAskDialog.vue'
import AppButton from '@/components/common/AppButton.vue'
import { KIND_ICONS } from '@/features/rooms/lib/placeView'
import { usePlacesDesk } from '@/features/rooms/model/composables/usePlaceActions'
import { usePlaces } from '@/features/rooms/model/composables/usePlacesRegister'
import { useCounted } from '@/lib/useCounted'
import { useKept } from '@/lib/useKept'

/**
 * Before a campus, building or room is deleted: a campus with buildings, a
 * building with rooms and a room with lectures stay, and may be closed, or
 * taken out of service, instead; what would follow it is said before it goes.
 */
const PAGE = 'pages.roomsManagement'
const KEY = `${PAGE}.deleteDialog`

const { t } = useI18n()
const counted = useCounted()
const desk = usePlacesDesk()
const { can } = usePlaces()

const kept = useKept(() => desk.pending.value)
const kind = computed(() => kept.value?.kind ?? 'room')

/** What keeps each kind, as the server counts it: how many it holds. */
const HOLDS = {
  campus: (view) => view.row.buildings_count,
  building: (view) => view.row.rooms_count,
  room: (view) => view.sessions,
}
const blocked = computed(() =>
  Boolean(kept.value && (HOLDS[kind.value](kept.value) || desk.refused.value)),
)
const closable = computed(() => blocked.value && kept.value.isOpen && can[kind.value].update.value)

const FACTS = {
  campus: (view) => [
    [
      'buildings',
      'bi bi-buildings',
      counted(`${PAGE}.buildings`, view.row.buildings_count, { zero: true }),
    ],
    [
      'rooms',
      'bi bi-door-open',
      counted(`${PAGE}.shown.rooms`, view.row.rooms_count, { zero: true }),
    ],
  ],
  building: (view) => [
    [
      'rooms',
      'bi bi-door-open',
      counted(`${PAGE}.shown.rooms`, view.row.rooms_count, { zero: true }),
    ],
    ['houses', 'bi bi-bank', counted(`${KEY}.houses`, view.houses.length, { zero: true })],
  ],
  room: (view) => [
    [
      'lectures',
      'bi bi-calendar-week',
      counted(`${PAGE}.details.week.lectures`, view.sessions, { zero: true }),
    ],
    ['equipment', 'bi bi-pc-display', counted(`${PAGE}.equipment`, view.equipment, { zero: true })],
  ],
}
const facts = computed(() =>
  kept.value
    ? FACTS[kind.value](kept.value).map(([key, icon, value]) => ({
        icon,
        label: t(`${KEY}.facts.${key}`),
        value,
      }))
    : [],
)

/** What follows it when it goes: the places it housed lose their seat, its equipment goes to the store. */
const note = computed(() => {
  const view = kept.value
  if (!view || blocked.value) return ''
  if (view.kind === 'building' && view.houses.length)
    return counted(`${KEY}.homeless`, view.houses.length)
  if (view.kind === 'room' && view.equipment) return counted(`${KEY}.toStore`, view.equipment)
  return ''
})
</script>
