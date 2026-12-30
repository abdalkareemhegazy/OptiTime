<template>
  <li class="held">
    <span class="ot-row__mark" aria-hidden="true"><i :class="loan.icon"></i></span>
    <div class="held__what">
      <p class="held__name">
        {{ loan.name }} <span class="ot-code" dir="ltr">{{ loan.tag }}</span>
      </p>
      <p v-if="loan.device" class="held__line">{{ loan.device }}</p>
      <p v-if="why" class="held__line">{{ why }}</p>
      <div>
        <Transition name="ot-fold">
          <div v-if="loan.confirmed" class="ot-fold">
            <p class="held__line">
              <i class="bi bi-check2-circle held__sure" aria-hidden="true"></i>
              {{ t(`${KEY}.mine.confirm.done`, { date: longDate(loan.confirmed) }) }}
            </p>
          </div>
          <div v-else class="ot-fold">
            <div class="held__ask">
              <AppButton
                icon="bi bi-check2"
                :loading="sending"
                size="small"
                @click="emit('confirm')"
              >
                {{ t(`${KEY}.mine.confirm.press`) }}
              </AppButton>
            </div>
          </div>
        </Transition>
      </div>
    </div>
    <div class="held__when">
      <LoanWay :way="loan.way" />
      <p class="held__ends">
        <span>{{ t(`${KEY}.mine.taken`, { date: longDate(loan.taken) }) }}</span>
        <span v-if="loan.due">
          {{ t(`${KEY}.${loan.overdue ? 'mine.wasDue' : 'due.on'}`, { date: longDate(loan.due) }) }}
        </span>
      </p>
    </div>
    <span class="ot-badge held__left" :class="look">{{ left }}</span>
  </li>
</template>

<script setup>
import { computed } from 'vue'
import AppButton from '@/components/common/AppButton.vue'
import { useEquipmentWords } from '@/features/equipment/model/composables/useEquipmentWords'
import LoanWay from '@/features/equipment/ui/components/LoanWay.vue'
import { asWritten, factLine, longDate } from '@/lib/formats'

/**
 * A device in the reader's hands: what it is and what for, that they received
 * it, or the press that says so, its time with them as a line, and how long
 * is left.
 */
const KEY = 'pages.equipment'
/** So many days before it is due, it is worth minding. */
const SOON = 2

const props = defineProps({
  /** As lib/custody.js reads a loan. */
  loan: { type: Object, required: true },
  /** That it was received is being said. */
  sending: { type: Boolean, default: false },
})
const emit = defineEmits(['confirm'])

const { t, dueIn } = useEquipmentWords()

const why = computed(() =>
  factLine([
    asWritten(props.loan.purpose),
    props.loan.from && t(`${KEY}.mine.from`, { name: props.loan.from }),
  ]),
)
const left = computed(() => dueIn({ due_on: props.loan.due, overdue: props.loan.overdue }))
const look = computed(() => {
  const { due: on, overdue, left: days } = props.loan
  if (overdue) return 'is-danger'
  return on && days <= SOON ? 'is-warning' : 'is-info'
})
</script>

<style scoped>
.held {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) minmax(0, 1fr) minmax(7rem, auto);
  align-items: center;
  gap: var(--ot-s-3) var(--ot-s-5);
  padding: var(--ot-s-4) var(--ot-s-5);
  animation: ot-settle var(--ot-d-stage) var(--ot-ease-out) both;
  animation-delay: calc(min(var(--i, 0), 8) * var(--ot-stagger));
}

.held + .held {
  border-block-start: 1px solid var(--ot-border-soft);
}

.held__what,
.held__when {
  display: grid;
  gap: var(--ot-s-1);
}

.held__when {
  gap: var(--ot-s-2);
}

.held p {
  margin: 0;
}

.held__name {
  font-weight: 700;
  line-height: var(--ot-lh-snug);
}

.held__line,
.held__ends {
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

.held__ask {
  padding-block-start: var(--ot-s-1);
}

.held__sure {
  color: var(--ot-success);
}

.held__ends {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  gap: 0 var(--ot-s-4);
}

/* Under the line's end, though the two do not fit side by side. */
.held__ends > :last-child:not(:first-child) {
  margin-inline-start: auto;
}

.held__left {
  justify-self: end;
}

@media (max-width: 860px) {
  .held {
    grid-template-columns: auto minmax(0, 1fr) auto;
    align-items: start;
    padding: var(--ot-s-4);
  }

  .held__when {
    grid-column: 1 / -1;
    grid-row: 2;
  }
}

@media (max-width: 460px) {
  .held {
    grid-template-columns: auto minmax(0, 1fr);
    gap: var(--ot-s-3);
  }

  .held__left {
    grid-column: 2;
    grid-row: 2;
    justify-self: start;
  }

  .held__when {
    grid-row: 3;
  }
}

@media (prefers-reduced-motion: reduce) {
  .held {
    animation: none;
  }
}
</style>
