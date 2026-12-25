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
import { STATE_LOOKS, STATES } from '@/features/plans/lib/planView'

/**
 * How study plans work: creating a plan, the figures and what is worth a
 * look, narrowing, a plan's own page, and a draft approved; then the three
 * states a plan is in.
 */
const KEY = 'pages.plans'
const STEPS = ['add', 'read', 'find', 'open', 'approve']
/** An archived plan is said as its own page says it. */
const TEXTS = { archived: 'page.head.archivedText' }

const { t } = useI18n()

const terms = computed(() =>
  STATES.map((key) => ({
    label: t(`${KEY}.states.${key}`),
    look: STATE_LOOKS[key],
    text: t(`${KEY}.${TEXTS[key] || `guide.terms.${key}`}`),
  })),
)
</script>
