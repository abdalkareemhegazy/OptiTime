<template>
  <button
    v-if="store.available"
    type="button"
    class="aib"
    :class="{ 'is-open': store.open }"
    :title="t('ai.assistant.open')"
    :aria-label="t('ai.assistant.open')"
    :aria-expanded="store.open ? 'true' : 'false'"
    @click="store.open = !store.open"
  >
    <i class="bi bi-stars" aria-hidden="true"></i>
    <span class="aib__text">{{ t('ai.assistant.short') }}</span>
  </button>
</template>

<script setup>
/**
 * The assistant's door, in the top bar of every page: shown only to someone
 * the AI layer is on for. What it may do is asked of the server at most every
 * few minutes, not on every page.
 */
import { onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { useAssistantStore } from '@/features/ai/model/stores/assistant.store'

const FRESH_MS = 5 * 60 * 1000
let checkedAt = 0

const { t } = useI18n()
const store = useAssistantStore()

onMounted(() => {
  if (store.status && Date.now() - checkedAt < FRESH_MS) return
  checkedAt = Date.now()
  store.refreshStatus()
})
</script>

<style scoped>
.aib {
  position: relative;
  display: inline-flex;
  align-items: center;
  gap: 7px;
  height: 40px;
  padding: 0 14px;
  border: 0;
  border-radius: var(--ot-r-pill);
  background: linear-gradient(120deg, var(--ot-brand-500), var(--ot-violet), #0891b2);
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: #fff;
  cursor: pointer;
  box-shadow: 0 10px 22px -14px var(--ot-violet);
  transition: transform var(--ot-d-fast) var(--ot-ease);
}

.aib:hover {
  transform: translateY(-1px);
}

.aib.is-open {
  box-shadow:
    0 0 0 3px color-mix(in srgb, var(--ot-violet) 25%, transparent),
    0 10px 22px -14px var(--ot-violet);
}

/* A slow drift of its colours, so it reads as alive without shouting. */
.aib {
  background-size: 220% 100%;
  animation: aib-drift 7s var(--ot-ease) infinite alternate;
}

@keyframes aib-drift {
  from {
    background-position: 0% 50%;
  }
  to {
    background-position: 100% 50%;
  }
}

.aib:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

@media (max-width: 760px) {
  .aib {
    width: 40px;
    padding: 0;
    justify-content: center;
  }

  .aib__text {
    display: none;
  }
}

@media (prefers-reduced-motion: reduce) {
  .aib {
    animation: none;
  }
}
</style>
