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
import { STATE_LOOKS, STATES } from '@/features/organization/lib/structureView'

/**
 * How the structure page works: its two sides, drawn as a chart, adding to
 * either, naming who leads each, the people of an office, narrowing, opening
 * one, and closing it rather than deleting it; then the three states a row is
 * in.
 */
const KEY = 'pages.organization'
const STEPS = ['sides', 'chart', 'add', 'lead', 'people', 'find', 'close']

const { t } = useI18n()

const terms = computed(() =>
  STATES.map((key) => ({
    label: t(`${KEY}.states.${key}`),
    look: STATE_LOOKS[key],
    text: t(`${KEY}.guide.terms.${key}`),
  })),
)
</script>
