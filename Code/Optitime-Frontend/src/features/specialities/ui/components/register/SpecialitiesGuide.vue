<template>
  <RegisterGuide
    :base="`${KEY}.guide`"
    :eyebrow="t(`${KEY}.title`)"
    :steps="STEPS"
    :terms="terms"
  />
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import RegisterGuide from '@/components/register/RegisterGuide.vue'
import { STATE_LOOKS, STATES } from '@/features/specialities/lib/specialityView'

/**
 * How specialities work: adding one, the figures, narrowing, one opened, and
 * switching it off or deleting it; then the four states a speciality is in.
 */
const KEY = 'pages.specialities'
const STEPS = ['add', 'read', 'find', 'open', 'retire']
/** An empty or a retired speciality is said as its details say it. */
const TEXTS = { empty: 'details.notes.empty', retired: 'details.notes.retired' }

const { t } = useI18n()

const terms = computed(() =>
  STATES.map((key) => ({
    label: t(`${KEY}.state.${key}`),
    look: STATE_LOOKS[key],
    text: t(`${KEY}.${TEXTS[key] || `guide.terms.${key}`}`),
  })),
)
</script>
