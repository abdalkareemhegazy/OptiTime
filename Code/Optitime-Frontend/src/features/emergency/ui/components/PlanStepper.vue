<template>
  <ol class="pst" :aria-label="t(`${KEY}.steps.label`)">
    <li
      v-for="(item, index) in items"
      :key="item.key"
      class="pst__step"
      :class="`is-${item.state}`"
      :aria-current="item.state === 'current' ? 'step' : undefined"
    >
      <button type="button" class="pst__btn" :disabled="!item.can" @click="$emit('go', item.key)">
        <span class="pst__dot" aria-hidden="true">
          <i v-if="item.state === 'done'" class="bi bi-check-lg"></i>
          <template v-else>{{ index + 1 }}</template>
        </span>
        <span class="pst__text">
          <b>{{ t(`${KEY}.steps.${item.key}`) }}</b>
          <small>{{ t(`${KEY}.steps.states.${item.state}`) }}</small>
        </span>
      </button>
      <span v-if="index < items.length - 1" class="pst__line" aria-hidden="true"></span>
    </li>
  </ol>
</template>

<script setup>
/**
 * Where a plan stands, in three steps: what closes and when, the lectures
 * reviewed, the plan applied (and everyone told). A step done or under way
 * can be gone back to.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { KEY } from '@/features/emergency/lib/emergency'

const props = defineProps({
  /** `scope` (choosing), `review` (prepared), or `done` (applied). */
  stage: { type: String, default: 'scope' },
  canEdit: { type: Boolean, default: false },
})

defineEmits(['go'])
const { t } = useI18n()

const items = computed(() => {
  const stage = props.stage
  return [
    {
      key: 'scope',
      state: stage === 'scope' ? 'current' : 'done',
      can: stage === 'review' && props.canEdit,
    },
    {
      key: 'review',
      state: stage === 'scope' ? 'todo' : stage === 'review' ? 'current' : 'done',
      can: stage !== 'scope',
    },
    {
      key: 'apply',
      state: stage === 'done' ? 'done' : 'todo',
      can: stage === 'review',
    },
  ]
})
</script>

<style scoped>
.pst {
  display: flex;
  align-items: center;
  gap: 10px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.pst__step {
  display: flex;
  flex: 1 1 0;
  align-items: center;
  gap: 10px;
  min-width: 0;
}

.pst__step:last-child {
  flex: 0 1 auto;
}

.pst__btn {
  display: flex;
  flex: none;
  align-items: center;
  gap: 10px;
  max-width: 100%;
  padding: 0;
  border: none;
  background: none;
  font: inherit;
  color: inherit;
  text-align: start;
  cursor: pointer;
}

.pst__btn:disabled {
  cursor: default;
}

.pst__btn:focus-visible {
  outline: none;
}

.pst__btn:focus-visible .pst__dot {
  box-shadow: var(--ot-ring);
}

.pst__dot {
  flex: none;
  display: grid;
  place-items: center;
  width: 34px;
  height: 34px;
  border: 2px solid var(--ot-border);
  border-radius: 50%;
  background: var(--ot-surface);
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text-muted);
  transition:
    background var(--ot-d-base) var(--ot-ease),
    border-color var(--ot-d-base) var(--ot-ease),
    box-shadow var(--ot-d-base) var(--ot-ease);
}

.pst__text {
  display: grid;
  min-width: 0;
}

.pst__text b {
  overflow: hidden;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.pst__text small {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.pst__line {
  flex: 1 1 auto;
  min-width: 16px;
  height: 2px;
  border-radius: 2px;
  background: var(--ot-border);
}

.pst__step.is-current .pst__dot {
  border-color: #e11d48;
  background: linear-gradient(135deg, #e11d48, #be123c);
  color: #fff;
  box-shadow: 0 0 0 5px color-mix(in srgb, #e11d48 14%, transparent);
}

.pst__step.is-current .pst__text small {
  font-weight: 600;
  color: #be123c;
}

.pst__step.is-done .pst__dot {
  border-color: #10b981;
  background: #10b981;
  color: #fff;
}

.pst__step.is-done .pst__text small {
  color: #047857;
}

.pst__step.is-done .pst__line {
  background: #10b981;
}

.pst__btn:not(:disabled):hover .pst__text b {
  text-decoration: underline;
  text-underline-offset: 3px;
}

@media (max-width: 640px) {
  .pst {
    gap: 6px;
  }

  .pst__step {
    gap: 6px;
  }

  .pst__btn {
    flex-direction: column;
    gap: 4px;
    text-align: center;
  }

  .pst__text small {
    display: none;
  }

  .pst__text b {
    font-size: var(--ot-t-xs);
    white-space: normal;
    line-height: var(--ot-lh-tight);
  }

  .pst__dot {
    width: 28px;
    height: 28px;
    font-size: var(--ot-t-xs);
  }

  .pst__line {
    align-self: flex-start;
    margin-top: 13px;
    min-width: 10px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .pst__dot {
    transition: none;
  }
}
</style>
