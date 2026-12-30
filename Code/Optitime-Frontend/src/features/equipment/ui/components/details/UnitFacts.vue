<template>
  <div class="ot-about">
    <p v-for="note in notes" :key="note.key" class="ot-note" :class="note.look">
      <i :class="note.icon" aria-hidden="true"></i>
      <span>{{ note.text }}</span>
      <AppButton
        v-if="note.to"
        class="ot-note__press"
        size="small"
        tag="RouterLink"
        :to="note.to"
        variant="quiet"
      >
        {{ note.press }}
      </AppButton>
    </p>

    <UnitActs :rare="false" :units="[view]">
      <AppButton
        v-if="reports"
        icon="bi bi-exclamation-triangle"
        size="small"
        tag="RouterLink"
        :to="newReport"
      >
        {{ t(`${KEY}.report`) }}
      </AppButton>
    </UnitActs>

    <section v-if="view.loan" class="ot-about">
      <h3 class="ot-form__title">{{ t(`${KEY}.loan.title`) }}</h3>
      <LoanWay :way="loanOfUnit(view).way" />
      <AppFacts :facts="loan" />
    </section>

    <AppFacts :facts="facts" />

    <UnitActs class="ot-about__more acts" rare :units="[view]" />
  </div>
</template>

<script setup>
import { computed } from 'vue'
import AppButton from '@/components/common/AppButton.vue'
import AppFacts from '@/components/common/AppFacts.vue'
import { loanOfUnit } from '@/features/equipment/lib/custody'
import { keyOf } from '@/features/equipment/lib/equipmentRegister'
import { useEquipment } from '@/features/equipment/model/composables/useEquipmentRegister'
import { useEquipmentWords } from '@/features/equipment/model/composables/useEquipmentWords'
import UnitActs from '@/features/equipment/ui/components/acts/UnitActs.vue'
import LoanWay from '@/features/equipment/ui/components/LoanWay.vue'
import { asWritten, factLine, inOrder, longDate, number } from '@/lib/formats'

/**
 * What a unit is, a line each: what somebody should see to about it said
 * first, then what may be done to it, whose hands it is in when it is lent,
 * and the device, its place, its purchase and how long it is covered and
 * expected to last; under them, what is rarely done to it.
 */
const PAGE = 'pages.equipment'
const KEY = `${PAGE}.details`

const props = defineProps({ view: { type: Object, required: true } })

const words = useEquipmentWords()
const { t, counted, owner, place, placeIn, due, dueIn, warranty, warrantyLeft, price } = words
const { can, shown, show } = useEquipment()

const reportOf = (id) => ({ name: 'maintenance-management', query: { report: id } })
const newReport = computed(() => ({
  name: 'maintenance-management',
  query: { new: 'equipment', target: props.view.id },
}))
/** A fault is reported of what is in service and not in repair already. */
const reports = computed(
  () => can.report.value && props.view.inService && !props.view.held && !broken.value,
)
const broken = computed(() => props.view.lacks.includes('unreported'))

const notes = computed(() => {
  const { view } = props
  const said = (key, values) => t(`${KEY}.notes.${key}`, values)
  return [
    view.state === 'missing' && {
      key: 'missing',
      look: 'is-danger',
      icon: 'bi bi-question-circle',
      text: said('missing', { place: place(view) }),
    },
    view.loan?.overdue && {
      key: 'overdue',
      look: 'is-danger',
      icon: 'bi bi-alarm',
      text: said('overdue', { name: view.loan.name, due: due(view.loan) }),
    },
    view.held && {
      key: 'held',
      look: 'is-warning',
      icon: 'bi bi-tools',
      text: said('held', { reference: view.held.reference }),
      to: can.upkeep.value ? reportOf(view.held.id) : null,
      press: said('seeReport'),
    },
    broken.value && {
      key: 'unreported',
      look: 'is-warning',
      icon: 'bi bi-tools',
      text: said('unreported'),
      to: can.report.value ? newReport.value : null,
      press: t(`${KEY}.report`),
    },
    view.lacks.includes('unconfirmed') && {
      key: 'unconfirmed',
      look: 'is-warning',
      icon: 'bi bi-person-exclamation',
      text: said('unconfirmed', { name: view.loan.name, date: longDate(view.loan.taken_at) }),
    },
    !view.inService && {
      key: 'retired',
      icon: 'bi bi-archive',
      text: said('retired', {
        date: longDate(view.retiredOn),
        why: t(`${PAGE}.retired.${view.retiredReason || 'unsaid'}`),
      }),
    },
    view.lacks.includes('warranty') && {
      key: 'warranty',
      icon: 'bi bi-shield-exclamation',
      text: said('warranty', { left: warrantyLeft(view.lot) }),
    },
    view.lacks.includes('life') && {
      key: 'life',
      icon: 'bi bi-hourglass-bottom',
      text: said('life', { date: longDate(view.lot.lifeEnds) }),
    },
  ].filter(Boolean)
})

/** Its room, lit on the drawing of its building. */
function seePlace() {
  const { room } = props.view
  show('plan', { room: room.id, at: room.building?.id ?? '' })
}

const line = ([key, value, more]) => ({
  label: t(`${KEY}.facts.${key}`),
  value: value || t(`${KEY}.notSaid`),
  ...more,
})

const loan = computed(() => {
  const one = props.view.loan
  return [
    ['with', one.name, { under: inOrder(one.number || one.contact) }],
    ['since', longDate(one.taken_at)],
    // Asked of whoever has an account to say it from.
    ...(one.borrower_id
      ? [['confirmed', longDate(one.confirmed_at) || t(`${KEY}.notConfirmed`)]]
      : []),
    one.due_on
      ? ['due', longDate(one.due_on), { under: dueIn(one), look: one.overdue ? 'ot-lack' : '' }]
      : ['due', due(one)],
    ...(one.purpose ? [['purpose', asWritten(one.purpose)]] : []),
  ].map(line)
})

const facts = computed(() => {
  const { view } = props
  const { lot } = view
  return [
    ['kind', view.name, { go: () => (shown.open = keyOf({ what: 'kind', id: view.kind.id })) }],
    ['place', place(view), { under: placeIn(view), go: view.room && seePlace }],
    ['owner', owner(view.kind)],
    ['device', lot.device],
    ['serial', view.serial, { ltr: true }],
    ['use', t(`${KEY}.use.${view.portable ? 'portable' : 'fixed'}`)],
    [
      'bought',
      longDate(lot.bought),
      { under: factLine([lot.row.supplier, lot.row.invoice_number]) },
    ],
    ['price', lot.price === null ? '' : price(lot.price, lot.currency), { under: worth.value }],
    ['warranty', warranty(lot), { under: lot.until ? warrantyLeft(lot) : '' }],
    [
      'life',
      lot.row.life_years ? counted(`${KEY}.years`, lot.row.life_years) : '',
      { under: lot.lifeEnds && t(`${KEY}.lifeEnds`, { date: longDate(lot.lifeEnds) }) },
    ],
    ['counted', longDate(view.countedOn) || t(`${KEY}.notCounted`)],
    ...(view.notes ? [['notes', asWritten(view.notes)]] : []),
  ].map(line)
})

/** What is left of its price, when its life says it. */
const worth = computed(() => {
  const { price: paid, worth: left, currency } = props.view.lot
  return paid && left !== null && number(left, 0) !== number(paid, 0)
    ? t(`${KEY}.worth`, { price: price(left, currency) })
    : ''
})
</script>

<style scoped>
.acts {
  display: block;
}
</style>
