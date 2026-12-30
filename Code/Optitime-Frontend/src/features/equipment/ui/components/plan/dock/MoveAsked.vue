<template>
  <div v-if="asked" ref="card" class="asked">
    <DockHead :icon="batch.units[0].icon">
      <template #title>{{ batchName(batch) }}</template>
      {{ t(`${KEY}.between`, { from: nameOf(batch.from), to: asked.to.name }) }}
    </DockHead>

    <ActForm
      act="move"
      :left="batch.left"
      :problems="problems"
      :send="(ids) => plan.send(ids, note.trim())"
      :units="going"
      @cancel="plan.cancel()"
      @done="plan.sent()"
    >
      <div class="ot-form__grid">
        <AppTextField
          v-if="some"
          v-model="count"
          :error="problems.count"
          :hint="t(`${KEY}.countHint`, { most: number(most) })"
          icon="bi bi-123"
          :label="t(`${KEY}.count`)"
          :max="most"
          :min="1"
          type="number"
        />
        <NoteField v-model="note" :most="500" />
        <div v-if="sorts && going.length < most" class="ot-form__set is-full">
          <span class="ot-field__label">{{ t(`${KEY}.first.label`) }}</span>
          <AppSegments v-model="first" :label="t(`${KEY}.first.label`)" :options="orders" />
        </div>
      </div>
    </ActForm>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import AppSegments from '@/components/common/AppSegments.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import DockHead from '@/components/register/DockHead.vue'
import { useEquipmentPlan } from '@/features/equipment/model/composables/useEquipmentPlan'
import { useEquipmentWords } from '@/features/equipment/model/composables/useEquipmentWords'
import ActForm from '@/features/equipment/ui/components/acts/ActForm.vue'
import NoteField from '@/features/equipment/ui/components/acts/NoteField.vue'
import { compareCodes, number } from '@/lib/formats'
import { useKept } from '@/lib/useKept'

/**
 * Units put down in another place, before they are moved: from where to
 * where, how many of them go, and which of them first, the ones that work or
 * the ones that do not.
 */
const KEY = 'pages.equipment.plan.dock'
const ORDERS = ['works', 'down']

const { t, batchName } = useEquipmentWords()
const plan = useEquipmentPlan()
const asked = useKept(() => plan.asked.value)
const batch = computed(() => asked.value.batch)
const nameOf = (key) => plan.placeOf(key)?.name ?? ''

/* ---- How many ---- */

const most = computed(() => batch.value.units.length)
/** Of one kind any number may go; of several, all of it goes. */
const some = computed(() => {
  const [first, ...others] = batch.value.units
  return others.length > 0 && others.every((unit) => unit.kind.id === first.kind.id)
})
const count = ref(String(batch.value.units.length))
const wanted = computed(() => (some.value ? Number(count.value) : most.value))
const problems = computed(() =>
  Number.isInteger(wanted.value) && wanted.value >= 1 && wanted.value <= most.value
    ? {}
    : { count: t(`${KEY}.countRange`, { most: number(most.value) }) },
)

/* ---- Which of them ---- */

const first = ref(ORDERS[0])
const orders = computed(() => ORDERS.map((value) => ({ value, label: t(`${KEY}.first.${value}`) })))
const isDown = (unit) => Number(unit.state !== 'works')
/** Some work and some do not: which go first is worth asking. */
const sorts = computed(() => new Set(batch.value.units.map(isDown)).size > 1)
const inOrder = computed(() => {
  const sign = first.value === ORDERS[0] ? 1 : -1
  return [...batch.value.units].sort(
    (a, b) => (isDown(a) - isDown(b)) * sign || compareCodes(a.tag, b.tag),
  )
})
const going = computed(() =>
  problems.value.count ? batch.value.units : inOrder.value.slice(0, wanted.value),
)

const note = ref('')
// Written over at once where there is a keyboard; on a phone it would come up over the drawing.
const card = ref(null)
onMounted(() => plan.drags.value && some.value && card.value.querySelector('input').select())
</script>

<style scoped>
.asked {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--ot-s-3);
}
</style>
