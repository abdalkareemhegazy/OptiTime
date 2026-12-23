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
import { STATE_LOOKS, STATES } from '@/features/programs/lib/programView'

/**
 * How the programmes page works: adding a programme, putting right what it
 * lacks, narrowing, opening one, and closing it rather than deleting it; then
 * the three states a programme is in.
 */
const KEY = 'pages.programs'
const STEPS = ['add', 'fix', 'find', 'open', 'close']
/** A closed programme is said as its details say it. */
const TEXTS = { closed: 'details.closeHint' }

const { t } = useI18n()

const terms = computed(() =>
  STATES.map((key) => ({
    label: t(`${KEY}.badge.${key}`),
    look: STATE_LOOKS[key],
    text: t(`${KEY}.${TEXTS[key] || `guide.terms.${key}`}`),
  })),
)
</script>
