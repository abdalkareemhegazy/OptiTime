<template>
  <div v-if="offered.length || $slots.default" class="acts">
    <div class="acts__row" :class="{ 'is-asking': chosen }">
      <AppButton
        v-for="act in offered"
        :key="act"
        :aria-expanded="FORMS[act] ? (chosen === act ? 'true' : 'false') : undefined"
        :aria-pressed="chosen === act ? 'true' : undefined"
        :icon="ACTS[act].icon"
        :loading="act === 'receipt' && Boolean(desk.papers.busy.value)"
        size="small"
        :variant="act === 'delete' ? 'danger' : 'ghost'"
        @click="press(act)"
      >
        {{ t(`pages.equipment.acts.names.${act}`) }}
      </AppButton>
      <slot />
    </div>

    <Transition name="ot-fold" @after-enter="intoSight">
      <div v-if="chosen" class="ot-fold">
        <div>
          <Transition name="ot-swap" mode="out-in" @after-enter="intoSight">
            <component
              :is="FORMS[chosen]"
              :key="chosen"
              v-bind="sorted"
              @cancel="chosen = ''"
              @done="finish"
            />
          </Transition>
        </div>
      </div>
    </Transition>
  </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import { ACTS, actsFor, sortedFor } from '@/features/equipment/lib/unitActs'
import { useEquipmentDesk } from '@/features/equipment/model/composables/useEquipmentDesk'
import { useEquipment } from '@/features/equipment/model/composables/useEquipmentRegister'
import AttachForm from '@/features/equipment/ui/components/acts/AttachForm.vue'
import ExtendForm from '@/features/equipment/ui/components/acts/ExtendForm.vue'
import LendForm from '@/features/equipment/ui/components/acts/LendForm.vue'
import MoveForm from '@/features/equipment/ui/components/acts/MoveForm.vue'
import PurchaseForm from '@/features/equipment/ui/components/acts/PurchaseForm.vue'
import RestoreForm from '@/features/equipment/ui/components/acts/RestoreForm.vue'
import RetireForm from '@/features/equipment/ui/components/acts/RetireForm.vue'
import StateForm from '@/features/equipment/ui/components/acts/StateForm.vue'
import TakeBackForm from '@/features/equipment/ui/components/acts/TakeBackForm.vue'
import TransferForm from '@/features/equipment/ui/components/acts/TransferForm.vue'
import { intoSight } from '@/lib/motion/intoSight'

/**
 * Everything that may be done to one unit or to several at once, a press
 * each; what one asks is written in place under them. The labels and
 * deleting have windows of their own, and a receipt is printed at once.
 * Where the units' details are read, the `rare` ones are under them and the
 * others over them.
 */
const FORMS = {
  takeBack: TakeBackForm,
  extend: ExtendForm,
  transfer: TransferForm,
  lend: LendForm,
  move: MoveForm,
  state: StateForm,
  purchase: PurchaseForm,
  attach: AttachForm,
  restore: RestoreForm,
  retire: RetireForm,
}

const props = defineProps({
  units: { type: Array, required: true },
  /** Only the rare ones, or only the others; every one when it is not said. */
  rare: { type: Boolean, default: undefined },
})
const emit = defineEmits(['done'])

const { t } = useI18n()
const { can } = useEquipment()
const desk = useEquipmentDesk()

const offered = computed(() =>
  actsFor(props.units, can).filter(
    (act) => props.rare === undefined || props.rare === Boolean(ACTS[act].rare),
  ),
)
const chosen = ref('')
const sorted = computed(() => sortedFor(chosen.value, props.units))
// Done, it may be done to none of them any more, and its form goes before it says so.
watch(offered, (acts) => {
  if (chosen.value && !acts.includes(chosen.value)) finish()
})

/** Those that ask nothing here. */
const ELSEWHERE = {
  receipt: desk.papers.saveReceipt,
  labels: desk.printLabels,
  delete: desk.askDelete,
}

function press(act) {
  if (ELSEWHERE[act]) ELSEWHERE[act](sortedFor(act, props.units).units)
  else chosen.value = chosen.value === act ? '' : act
}

/** In new hands they stay chosen: the paper signed for them comes next. */
const HANDED = ['lend', 'transfer']
function finish() {
  const done = chosen.value
  chosen.value = ''
  if (!HANDED.includes(done)) emit('done')
}
</script>

<style scoped>
.acts {
  container: acts / inline-size;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
}

.acts__row {
  display: flex;
  flex-wrap: wrap;
  gap: var(--ot-s-2);
}

.acts .ot-fold > div > * {
  margin-block-start: var(--ot-s-3);
}

/* On a phone what is being asked has the room: the other presses wait until it is done or given up. */
@container acts (max-width: 560px) {
  .acts__row.is-asking > :not([aria-pressed='true']) {
    display: none;
  }
}

/* And in a line of the drawing's card it is written on the line itself, with no box of its own to take from it. */
@container acts (max-width: 300px) {
  .acts :deep(.ot-form__nest) {
    padding: 0;
    border: 0;
    background: none;
  }
}
</style>
