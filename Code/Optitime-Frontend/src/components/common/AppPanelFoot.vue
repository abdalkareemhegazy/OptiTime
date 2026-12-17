<template>
  <Transition name="panel-foot" mode="out-in">
    <div v-if="asking" key="asking" class="foot is-asking">
      <p class="foot__status">
        <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>{{ question }}
      </p>
      <div class="foot__actions">
        <AppButton variant="quiet" @click="emit('keep')">{{ keepLabel }}</AppButton>
        <AppButton :icon="discardIcon" :loading="busy" variant="danger" @click="emit('discard')">
          {{ discardLabel }}
        </AppButton>
      </div>
    </div>
    <div v-else key="main" class="foot">
      <p class="foot__status" role="status" aria-live="polite">
        <span v-if="error" class="foot__error">
          <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>{{ error }}
        </span>
        <template v-else-if="unsaved">
          <span class="foot__dot" aria-hidden="true"></span>{{ unsaved }}
        </template>
        <slot v-else name="status" />
      </p>
      <div class="foot__actions"><slot /></div>
    </div>
  </Transition>
</template>

<script setup>
import AppButton from '@/components/common/AppButton.vue'

/**
 * The foot of a panel that changes something: what stands (a refusal, unsaved
 * changes, or the status slot) beside its buttons (the default slot). Asked to
 * close with changes unsaved, it asks first: keep editing, or let them go.
 */
defineProps({
  /** It is asking whether to let the changes go. */
  asking: { type: Boolean, default: false },
  question: { type: String, default: '' },
  keepLabel: { type: String, default: '' },
  discardLabel: { type: String, default: '' },
  discardIcon: { type: String, default: 'bi bi-arrow-counterclockwise' },
  /** What was said yes to is being done. */
  busy: { type: Boolean, default: false },
  /** What the server refused, said in red. */
  error: { type: String, default: '' },
  /** Said while changes are unsaved: its words, or nothing. */
  unsaved: { type: String, default: '' },
})
const emit = defineEmits(['keep', 'discard'])
</script>

<style scoped>
.foot {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--ot-s-2) var(--ot-s-4);
}

.foot__status {
  display: inline-flex;
  flex: 1 1 14em;
  align-items: center;
  gap: var(--ot-s-2);
  min-inline-size: 0;
  margin: 0;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

.foot.is-asking .foot__status {
  font-weight: 600;
  color: var(--ot-warning);
}

.foot__error {
  display: inline-flex;
  align-items: flex-start;
  gap: var(--ot-s-2);
  font-weight: 600;
  color: var(--ot-danger);
}

.foot__dot {
  inline-size: var(--ot-s-2);
  block-size: var(--ot-s-2);
  border-radius: 50%;
  background: var(--ot-warning);
  animation: ot-blink 1.6s var(--ot-ease-in-out) infinite;
}

.foot__actions {
  display: flex;
  flex-wrap: wrap;
  gap: var(--ot-s-2);
  margin-inline-start: auto;
}

.panel-foot-enter-active,
.panel-foot-leave-active {
  transition:
    opacity var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-out);
}

.panel-foot-enter-from,
.panel-foot-leave-to {
  opacity: 0;
  transform: translateY(var(--ot-s-2));
}

@media (prefers-reduced-motion: reduce) {
  .foot__dot {
    animation: none;
  }
}
</style>
