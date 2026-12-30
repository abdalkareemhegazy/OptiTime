<template>
  <form class="ot-form__nest" novalidate @submit.prevent="submit">
    <header class="ot-form__head">
      <h3 class="ot-form__title">{{ counted(`${KEY}.titles.${act}`, units.length, {}, one) }}</h3>
      <p v-for="{ why, count } in left" :key="why" class="ot-form__hint">
        {{ counted(`${KEY}.left.${why}`, count) }}
      </p>
    </header>

    <slot :wrong="tried ? problems : {}" />

    <p v-if="refusal" class="ot-note is-danger" role="alert">
      <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>
      <span>{{ refusal }}</span>
    </p>

    <footer class="ot-form__actions">
      <AppButton :disabled="busy" size="small" variant="quiet" @click="emit('cancel')">
        {{ t('common.actions.cancel') }}
      </AppButton>
      <AppButton
        :icon="ACTS[act].icon"
        :loading="busy"
        size="small"
        type="submit"
        variant="primary"
      >
        {{ t(`${KEY}.confirm.${ends || act}`) }}
      </AppButton>
    </footer>
  </form>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { useToast } from 'vue-toastification'
import AppButton from '@/components/common/AppButton.vue'
import { ACTS } from '@/features/equipment/lib/unitActs'
import { useEquipmentWords } from '@/features/equipment/model/composables/useEquipmentWords'
import { useRefusal } from '@/features/equipment/model/composables/useRefusal'

/**
 * The frame of everything done to units in place: to how many, which are
 * left out and why, what is asked (the slot, with what is wrong in it once it
 * was tried), what the server refused, and the two presses that end it.
 */
const KEY = 'pages.equipment.acts'

const props = defineProps({
  act: { type: String, required: true },
  units: { type: Array, required: true },
  /** What it comes to, where that is not what the act is called by. */
  ends: { type: String, default: '' },
  /** @type {import('vue').PropType<Array<{ why: string, count: number }>>} */
  left: { type: Array, default: () => [] },
  /** What is not right yet, by field, in words. */
  problems: { type: Object, default: () => ({}) },
  /** Does it to the units of these ids. */
  send: { type: Function, required: true },
})
const emit = defineEmits(['done', 'cancel'])

const { t, counted } = useEquipmentWords()
const toast = useToast()
const sayRefusal = useRefusal()

const tried = ref(false)
const busy = ref(false)
const refusal = ref('')
/** One unit is called by its tag. */
const one = computed(() => ({ tag: props.units[0]?.tag }))

// Something else is asked: what was refused before is said no more.
watch(
  () => [props.units, props.problems],
  () => (refusal.value = ''),
)

async function submit() {
  tried.value = true
  if (busy.value || Object.keys(props.problems).length) return
  const { units, act, ends } = props
  const said = counted(`${KEY}.done.${ends || act}`, units.length, {}, one.value)
  busy.value = true
  refusal.value = ''
  try {
    await props.send(units.map((unit) => unit.id))
    toast.success(said)
    emit('done')
  } catch (error) {
    refusal.value = sayRefusal(error)
  } finally {
    busy.value = false
  }
}
</script>
