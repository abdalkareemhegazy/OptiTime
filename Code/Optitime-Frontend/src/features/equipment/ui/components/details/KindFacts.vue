<template>
  <div class="ot-about">
    <div class="ot-presses">
      <AppButton icon="bi bi-list-ul" size="small" @click="show('units', { kind: view.id })">
        {{ t(`${KEY}.seeUnits`) }}
      </AppButton>
      <AppButton icon="bi bi-map" size="small" @click="show('plan', { kind: view.id })">
        {{ t(`${KEY}.seePlan`) }}
      </AppButton>
      <AppButton
        v-if="can.create.value"
        icon="bi bi-plus-lg"
        size="small"
        @click="desk.editor.openMore(view)"
      >
        {{ t(`${KEY}.more`) }}
      </AppButton>
    </div>

    <ul class="ot-bars" :aria-label="t(`${KEY}.states`)">
      <li
        v-for="(state, index) in states"
        :key="state.key"
        class="ot-bars__item"
        :style="{ '--i': index, '--p': `${state.share}%`, '--tint': STATE_INKS[state.key] }"
      >
        <b>{{ t(`${PAGE}.states.${state.key}`) }}</b>
        <span>{{ devices(state.count) }}</span>
        <span class="ot-bars__bar" aria-hidden="true"><span></span></span>
      </li>
    </ul>

    <AppFacts :facts="facts" />

    <div class="ot-about__more">
      <AppButton icon="bi bi-qr-code" variant="quiet" @click="desk.printLabels(view.units)">
        {{ t(`${KEY}.labels`) }}
      </AppButton>
      <AppButton
        v-if="can.delete.value"
        icon="bi bi-trash3"
        variant="danger"
        @click="desk.askDelete(unitsOf(view.id))"
      >
        {{ t(`${KEY}.delete`) }}
      </AppButton>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import AppButton from '@/components/common/AppButton.vue'
import AppFacts from '@/components/common/AppFacts.vue'
import { STATES, STATE_INKS } from '@/features/equipment/lib/equipment'
import { useEquipmentDesk } from '@/features/equipment/model/composables/useEquipmentDesk'
import { useEquipment } from '@/features/equipment/model/composables/useEquipmentRegister'
import { useEquipmentWords } from '@/features/equipment/model/composables/useEquipmentWords'
import { listFormat } from '@/lib/formats'

/**
 * What a kind of equipment is: how many of it stand in each state, whose it
 * is, which devices it is made of, and what it cost and is worth now; from
 * here to its units one by one, to where they stand, and to more of it.
 */
const PAGE = 'pages.equipment'
const KEY = `${PAGE}.details.ofKind`

const props = defineProps({ view: { type: Object, required: true } })

const { t, locale, counted, devices, owner, spread, price } = useEquipmentWords()
const { can, unitsOf, show } = useEquipment()
const desk = useEquipmentDesk()

const states = computed(() =>
  STATES.map((key) => ({ key, count: props.view.states[key] }))
    .filter((state) => state.count)
    .map((state) => ({ ...state, share: (state.count / props.view.count) * 100 })),
)

/** What its units cost and are worth, a sum for each money they were paid in. */
const sums = computed(() => {
  const all = new Map()
  for (const { lot } of props.view.units) {
    if (lot.price === null) continue
    const sum = all.get(lot.currency) ?? { paid: 0, worth: 0 }
    all.set(lot.currency, { paid: sum.paid + lot.price, worth: sum.worth + lot.worth })
  }
  return [...all]
})
const inMoney = (which) =>
  sums.value.map(([currency, sum]) => price(sum[which], currency)).join(' · ')

const facts = computed(() => {
  const { view } = props
  const unpriced = view.units.filter((unit) => unit.lot.price === null).length
  return [
    ['category', t(`${PAGE}.categories.${view.category}`)],
    ['owner', owner(view)],
    ['where', spread(view)],
    ['devices', view.devices.length ? listFormat(locale.value).format(view.devices) : ''],
    [
      'cost',
      inMoney('paid'),
      {
        under: [
          sums.value.length && t(`${PAGE}.details.worth`, { price: inMoney('worth') }),
          sums.value.length && unpriced && counted(`${KEY}.unpriced`, unpriced),
        ]
          .filter(Boolean)
          .join(' · '),
      },
    ],
    ...(view.altName ? [['altName', view.altName]] : []),
  ].map(([key, value, more]) => ({
    label: t(`${KEY}.facts.${key}`),
    value: value || t(`${PAGE}.details.notSaid`),
    ...more,
  }))
})
</script>
