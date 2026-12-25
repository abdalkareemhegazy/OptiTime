<template>
  <span class="standing" :class="`is-${said.tone}`">{{ said.text }}</span>
</template>

<script setup>
import { computed } from 'vue'
import { usePlanWords } from '@/features/plans/model/composables/usePlanWords'

/** What a plan's report found, in a line of its colour. */
const props = defineProps({ view: { type: Object, required: true } })
const { standing } = usePlanWords()
const said = computed(() => standing(props.view))
</script>

<style scoped>
.standing {
  font-size: var(--ot-t-sm);
}

.is-danger {
  font-weight: 600;
  color: var(--ot-danger);
}

.is-success {
  font-weight: 600;
  color: var(--ot-success);
}

.is-quiet {
  color: var(--ot-text-muted);
}

.is-faint {
  color: var(--ot-text-faint);
}
</style>
