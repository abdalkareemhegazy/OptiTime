<template>
  <dl class="ot-facts">
    <div
      v-for="(fact, index) in facts"
      :key="fact.label"
      class="ot-facts__item"
      :style="{ '--i': index }"
    >
      <dt>{{ fact.label }}</dt>
      <dd>
        <button v-if="fact.go" type="button" class="ot-link" @click="fact.go()">
          {{ fact.value }}
        </button>
        <a v-else-if="fact.href" class="ot-link" :href="fact.href" rel="noopener" target="_blank">
          {{ fact.value }} <i class="bi bi-box-arrow-up-left" aria-hidden="true"></i>
        </a>
        <span v-else :dir="fact.ltr ? 'ltr' : undefined">{{ fact.value }}</span>
        <small v-if="fact.under" class="ot-facts__under" :class="fact.look">{{ fact.under }}</small>
      </dd>
    </div>
  </dl>
</template>

<script setup>
/**
 * What a thing is, a line each, in its details: a line may go somewhere on
 * the page, or open an address beside it, and may have a second one under it.
 */
defineProps({
  /** @type {import('vue').PropType<Array<{ label: string, value: string, under?: string, look?: string, go?: () => void, href?: string, ltr?: boolean }>>} */
  facts: { type: Array, required: true },
})
</script>
