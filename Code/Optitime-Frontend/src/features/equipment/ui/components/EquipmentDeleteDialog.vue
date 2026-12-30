<template>
  <AppAskDialog
    :open="Boolean(desk.pending.value)"
    :advice="retirable ? t(`${KEY}.advice`) : ''"
    :blocked="blocked"
    :busy="desk.busy.value"
    :cancel-label="t(`common.actions.${blocked ? 'close' : 'cancel'}`)"
    :code="one?.tag"
    :confirm-label="counted(`${KEY}.confirm`, units.length)"
    :error="desk.refusal.value"
    :facts="facts"
    :icon="blocked ? 'bi bi-person-check' : 'bi bi-trash3'"
    :name="one?.name"
    :text="t(`${KEY}.${blocked ? 'blockedText' : 'text'}`)"
    :thing-icon="one?.icon"
    :title="blocked ? t(`${KEY}.blockedTitle`) : counted(`${KEY}.title`, units.length)"
    @cancel="desk.cancelDelete"
    @confirm="desk.confirmDelete"
  />
</template>

<script setup>
import { computed } from 'vue'
import AppAskDialog from '@/components/common/AppAskDialog.vue'
import { kindsOf } from '@/features/equipment/lib/equipmentRegister'
import { useEquipmentDesk } from '@/features/equipment/model/composables/useEquipmentDesk'
import { useEquipmentWords } from '@/features/equipment/model/composables/useEquipmentWords'
import { listFormat } from '@/lib/formats'
import { useKept } from '@/lib/useKept'

/**
 * Before units are deleted: how many, of what and where they are, and that
 * their story goes with them. Those in somebody's hands stay until they are
 * back; what only left service is retired instead, and keeps its record.
 */
const KEY = 'pages.equipment.delete'

const { t, locale, counted, devices, place, spread } = useEquipmentWords()
const desk = useEquipmentDesk()

const kept = useKept(() => desk.pending.value)
const units = computed(() => kept.value ?? [])
const one = computed(() => (units.value.length === 1 ? units.value[0] : null))
const lent = computed(() => units.value.filter((unit) => unit.loan).length)
const blocked = computed(() => lent.value > 0)
const retirable = computed(() => !blocked.value && units.value.some((unit) => unit.inService))

const facts = computed(() => {
  if (!units.value.length) return []
  const kinds = kindsOf(units.value)
  return [
    !one.value && ['count', 'bi bi-123', devices(units.value.length)],
    !one.value && [
      'kinds',
      'bi bi-box-seam',
      listFormat(locale.value).format(kinds.map((kind) => kind.name)),
    ],
    ['where', 'bi bi-door-open', one.value ? place(one.value) : spread(placed.value)],
    lent.value && ['lent', 'bi bi-person-check', devices(lent.value)],
  ]
    .filter(Boolean)
    .map(([key, icon, value]) => ({ icon, label: t(`${KEY}.facts.${key}`), value }))
})
/** Of several, how many rooms they are in, and how many are in a store. */
const placed = computed(() => ({
  rooms: new Set(units.value.map((unit) => unit.room?.id).filter(Boolean)).size,
  stored: units.value.filter((unit) => !unit.room).length,
}))
</script>
