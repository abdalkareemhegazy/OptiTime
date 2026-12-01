<template>
  <div class="rs" role="group" :aria-label="t('account.roleSwitcher.title')">
    <div class="rs__head">
      <span class="rs__label">{{ t('account.roleSwitcher.title') }}</span>
      <span class="rs__hint">{{ t('account.roleSwitcher.hint') }}</span>
    </div>
    <button
      v-for="(role, index) in authStore.roles"
      :key="role.assignmentId ?? role.key"
      type="button"
      class="rs__role"
      :class="{ 'is-active': role.key === authStore.roleKey }"
      :style="{ '--role': role.color, '--i': index }"
      :aria-pressed="role.key === authStore.roleKey"
      @click="pick(role)"
    >
      <span class="rs__swatch" aria-hidden="true"></span>
      <span class="rs__text">
        <strong>{{ roleName(role) }}</strong>
        <small>
          {{ scopeLabel(role) }}
          <template v-if="role.endsAt">
            · {{ t('account.roleSwitcher.until', { date: formatDay(role.endsAt) }) }}</template
          >
        </small>
      </span>
      <i
        v-if="role.key === authStore.roleKey"
        class="bi bi-check2 rs__check"
        aria-hidden="true"
      ></i>
    </button>
  </div>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import { formatDay, roleName, scopeLabel } from '@/lib/roleLabels'
import { useAuthStore } from '@/store/auth.store'

const emit = defineEmits(['switched'])

const { t } = useI18n()
const authStore = useAuthStore()

function pick(role) {
  if (role.key === authStore.roleKey) return
  if (authStore.switchRole(role.key)) emit('switched', role)
}
</script>

<style scoped>
.rs {
  display: grid;
  gap: 4px;
  padding: 4px 2px 8px;
  margin-bottom: 6px;
  border-bottom: 1px solid var(--ot-border-soft);
}

.rs__head {
  display: grid;
  gap: 1px;
  padding: 4px 8px 6px;
}

.rs__label {
  font-size: 0.58rem;
  font-weight: 700;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: var(--ot-text-faint);
}

.rs__hint {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.rs__role {
  display: flex;
  align-items: center;
  gap: 10px;
  width: 100%;
  padding: 8px 10px;
  border: 1px solid transparent;
  border-radius: var(--ot-r-sm);
  background: transparent;
  color: var(--ot-text);
  font: inherit;
  text-align: start;
  cursor: pointer;
  animation: rs-in 320ms var(--ot-ease-out) both calc(var(--i) * 50ms);
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    border-color var(--ot-d-fast) var(--ot-ease);
}

.rs__role:hover {
  background: var(--ot-surface-2);
}

.rs__role.is-active {
  background: color-mix(in srgb, var(--role) 10%, transparent);
  border-color: color-mix(in srgb, var(--role) 35%, transparent);
}

.rs__swatch {
  width: 10px;
  height: 28px;
  flex-shrink: 0;
  border-radius: var(--ot-r-pill);
  background: linear-gradient(180deg, var(--role), color-mix(in srgb, var(--role) 55%, #ffffff));
  box-shadow: 0 4px 10px color-mix(in srgb, var(--role) 35%, transparent);
}

.rs__text {
  display: grid;
  min-width: 0;
  flex: 1;
}

.rs__text strong {
  font-size: var(--ot-t-sm);
  font-weight: 800;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.rs__text small {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.rs__check {
  color: var(--role);
  font-size: 16px;
}

@keyframes rs-in {
  from {
    opacity: 0;
    transform: translateY(4px);
  }
}

@media (prefers-reduced-motion: reduce) {
  .rs__role {
    animation: none;
  }
}
</style>
