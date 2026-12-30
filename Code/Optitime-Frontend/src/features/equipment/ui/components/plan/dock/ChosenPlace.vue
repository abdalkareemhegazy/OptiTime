<template>
  <div v-if="place" class="chosen">
    <DockHead :icon="place.icon">
      <template #title>
        {{ place.name }}
        <span v-if="place.code" class="ot-code" dir="ltr">{{ place.code }}</span>
      </template>
      {{ facts }}
      <template #end>
        <AppButton
          :aria-label="t(`${KEY}.close`)"
          icon="bi bi-x-lg"
          size="small"
          variant="quiet"
          @click="plan.choose(place.key)"
        />
      </template>
    </DockHead>

    <div v-if="hold.kinds.length" class="chosen__held">
      <ul class="ot-lines">
        <PlacedKind
          v-for="kind in hold.kinds"
          :key="kind.id"
          :from="place.key"
          :kind="kind"
          :open="opened === kind.id"
          @toggle="opened = opened === kind.id ? '' : kind.id"
        />
      </ul>
    </div>

    <div class="ot-presses">
      <AppButton
        v-for="act in acts"
        :key="act.key"
        :icon="act.icon"
        :loading="act.key === 'putBack' && busy"
        size="small"
        :variant="act.variant ?? 'ghost'"
        @click="act.go()"
      >
        {{ act.label }}
      </AppButton>
    </div>
  </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { useToast } from 'vue-toastification'
import AppButton from '@/components/common/AppButton.vue'
import DockHead from '@/components/register/DockHead.vue'
import { SHARED, STORE } from '@/features/equipment/lib/unitView'
import { useEquipmentDesk } from '@/features/equipment/model/composables/useEquipmentDesk'
import { useEquipmentPlan } from '@/features/equipment/model/composables/useEquipmentPlan'
import { useEquipment } from '@/features/equipment/model/composables/useEquipmentRegister'
import { useEquipmentWords } from '@/features/equipment/model/composables/useEquipmentWords'
import { useRefusal } from '@/features/equipment/model/composables/useRefusal'
import PlacedKind from '@/features/equipment/ui/components/plan/dock/PlacedKind.vue'
import { factLine } from '@/lib/formats'
import { useKept } from '@/lib/useKept'

/**
 * What is in the room or the store chosen, a line for each kind, with
 * everything that may be done to it there: more is put in, all of it is
 * moved, or it is shown unit by unit.
 */
const KEY = 'pages.equipment.plan.dock'

const { t, counted, devices } = useEquipmentWords()
const { can, narrowed, show } = useEquipment()
const desk = useEquipmentDesk()
const plan = useEquipmentPlan()
const toast = useToast()
const sayRefusal = useRefusal()

const place = useKept(() => plan.chosen.value)
const hold = computed(() => plan.held.value(place.value.key))
const opened = ref('')
watch(
  () => place.value?.key,
  () => (opened.value = ''),
)

const facts = computed(() =>
  factLine([
    place.value.under,
    narrowed.value
      ? counted('pages.equipment.plan.matches', hold.value.count, { zero: true })
      : devices(hold.value.count),
  ]),
)

/** The units here one by one; a store's are its owner's in no room. */
const asOnList = computed(() => {
  const { room, owner } = place.value
  return room ? { room: room.id } : { branch: STORE, owner }
})
/** New ones put in from here: in a store, of its owner. */
const asNew = computed(() => {
  const { room, owner } = place.value
  if (room) return { room_id: room.id }
  return owner === SHARED ? {} : { faculty_id: owner }
})

const busy = ref(false)
async function putBack() {
  if (busy.value) return
  const count = plan.before.value.ids.length
  busy.value = true
  try {
    await plan.putBack()
    toast.success(counted(`${KEY}.wentBack`, count))
  } catch (error) {
    toast.error(sayRefusal(error))
  } finally {
    busy.value = false
  }
}

const acts = computed(() => {
  const { before } = plan
  const back = before.value?.at === place.value.key && plan.placeOf(before.value.from)
  const all = plan.batchOf(hold.value.units, place.value.key)
  return [
    back && {
      key: 'putBack',
      icon: 'bi bi-arrow-counterclockwise',
      label: t(`${KEY}.putBack`, { place: back.name }),
      variant: 'primary',
      go: putBack,
    },
    can.create.value && {
      key: 'add',
      icon: 'bi bi-plus-lg',
      label: t(`${KEY}.add`),
      go: () => desk.editor.openCreate(asNew.value),
    },
    can.update.value &&
      hold.value.kinds.length > 1 &&
      all.units.length && {
        key: 'moveAll',
        icon: 'bi bi-arrows-move',
        label: t(`${KEY}.moveAll`),
        go: () => plan.pickUp(all),
      },
    hold.value.count && {
      key: 'list',
      icon: 'bi bi-list-ul',
      label: t(`${KEY}.each`),
      go: () => show('units', asOnList.value),
    },
  ].filter(Boolean)
})
</script>

<style scoped>
.chosen {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--ot-s-3);
}

/* Many kinds are scrolled in the card: the room they are in stays in sight over it. */
.chosen__held {
  max-block-size: min(19rem, 42dvh);
  overflow: hidden auto;
  overscroll-behavior: contain;
  border-radius: var(--ot-r-md);
  transition: max-block-size var(--ot-d-slow) var(--ot-ease-out);
}

/* What is being asked of some of them has the room it needs. */
.chosen__held:has(.ot-form__nest) {
  max-block-size: 62dvh;
}
</style>
