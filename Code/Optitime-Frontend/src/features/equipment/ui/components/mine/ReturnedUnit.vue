<template>
  <li class="ot-row back">
    <span class="ot-row__mark" aria-hidden="true"><i :class="loan.icon"></i></span>
    <span class="ot-row__body">
      <span class="back__name">
        {{ loan.name }} <span class="ot-code" dir="ltr">{{ loan.tag }}</span>
      </span>
      <span class="ot-row__meta">{{ t(`${KEY}.story.between`, { first, last }) }}</span>
    </span>
    <span class="ot-badge back__as" :class="STATUS_LOOKS[loan.as]">{{
      t(`${KEY}.mine.back.${loan.as}`)
    }}</span>
  </li>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { STATUS_LOOKS } from '@/features/equipment/lib/equipment'
import { longDate } from '@/lib/formats'

/** A device the reader had and gave back: from when to when, and as what it came back. */
const KEY = 'pages.equipment'

const props = defineProps({
  /** As lib/custody.js reads a loan. */
  loan: { type: Object, required: true },
})

const { t } = useI18n()
const first = computed(() => longDate(props.loan.taken))
const last = computed(() => longDate(props.loan.returned))
</script>

<style scoped>
.back__name {
  font-weight: 600;
  line-height: var(--ot-lh-snug);
}

@media (max-width: 560px) {
  .back {
    grid-template-columns: auto minmax(0, 1fr);
    align-items: start;
    gap: var(--ot-s-2) var(--ot-s-3);
    padding-inline: var(--ot-s-4);
  }

  .back__as {
    grid-column: 2;
    justify-self: start;
  }
}
</style>
