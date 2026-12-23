<template>
  <div class="ot-about">
    <p class="ot-paper__sub">{{ t(`${KEY}.yearsHint`) }}</p>
    <ol class="ot-bars">
      <li
        v-for="(span, index) in view.spans"
        :key="span.year"
        class="ot-bars__item"
        :style="{ '--i': index, '--p': `${(span.students / most) * 100}%` }"
      >
        <b>{{ t(`${KEY}.year`, { n: span.year }) }}</b>
        <b>
          {{ counted('pages.programs.students', span.students, { zero: true }) }}
        </b>
        <span class="ot-bars__bar" aria-hidden="true"><span></span></span>
        <span class="ot-bars__sub">{{ t(`${KEY}.range`, { from: span.from, to: span.to }) }}</span>
      </li>
    </ol>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useCounted } from '@/lib/useCounted'

/** A programme's years of study: the completed hours each runs from and to, and how many students are in it. */
const KEY = 'pages.programs.details'

const props = defineProps({ view: { type: Object, required: true } })

const { t } = useI18n()
const counted = useCounted()
const most = computed(() => Math.max(1, ...props.view.spans.map((span) => span.students)))
</script>
