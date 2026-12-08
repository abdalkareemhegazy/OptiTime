<template>
  <SettingsCard
    anchor="sys-maintenance"
    :description="t(`${KEY}.subtitle`)"
    :dirty="dirty"
    icon="bi bi-cone-striped"
    :note="t(`${KEY}.note`)"
    note-icon="bi bi-shield-lock"
    :revealed="revealed"
    :save-disabled="Object.keys(issues).length > 0 || !canManage || !ready"
    :saving="saving"
    :style="{ '--reveal-delay': '0ms' }"
    :title="t(`${KEY}.title`)"
    @discard="$emit('discard')"
    @save="$emit('save')"
  >
    <!-- Where things stand now -->
    <div
      class="state"
      :class="[`state--${stateKey}`, { 'is-loading': !ready }]"
      role="status"
      :aria-busy="!ready ? 'true' : undefined"
    >
      <span class="state__beacon" aria-hidden="true">
        <span class="state__ring"></span>
        <i :class="stateIcon"></i>
      </span>
      <div class="state__text">
        <strong v-if="!ready">{{ t(`${KEY}.state.loading`) }}</strong>
        <strong v-else>{{ t(`${KEY}.state.${stateKey}`) }}</strong>
        <span v-if="!ready"></span>
        <span v-else-if="stateKey === 'scheduled'">
          {{ t(`${KEY}.state.scheduledAt`, { at: formatAt(state.starts_at) }) }}
        </span>
        <span v-else-if="stateKey === 'active' && state.ends_at">
          {{ t(`${KEY}.state.until`, { at: formatAt(state.ends_at) }) }}
        </span>
        <span v-else-if="stateKey === 'active'">{{ t(`${KEY}.state.untilOff`) }}</span>
        <span v-else>{{ t(`${KEY}.state.openText`) }}</span>
      </div>
    </div>

    <SettingsRow align="end" :hint="t(`${KEY}.modeHint`)" :index="1" :label="t(`${KEY}.mode`)">
      <SettingsSegmented
        :disabled="!canManage || !ready"
        :label="t(`${KEY}.mode`)"
        :model-value="draft.mode"
        :options="modes"
        @update:model-value="$emit('change', 'mode', $event)"
      />
    </SettingsRow>

    <transition name="expand">
      <div v-if="draft.mode !== 'off'" class="more">
        <SettingsRow
          v-if="draft.mode === 'window'"
          for-id="maint-start"
          :hint="t(`${KEY}.startHint`)"
          :index="2"
          :label="t(`${KEY}.start`)"
        >
          <div class="when">
            <input
              id="maint-start"
              class="when__input"
              :value="draft.startsAt"
              :class="{ 'is-invalid': issues.startsAt }"
              :disabled="!canManage || !ready"
              type="datetime-local"
              @input="$emit('change', 'startsAt', $event.target.value)"
            />
            <p v-if="issues.startsAt" class="when__error" role="alert">{{ issues.startsAt }}</p>
          </div>
        </SettingsRow>

        <SettingsRow
          for-id="maint-end"
          :hint="t(`${KEY}.endHint`)"
          :index="3"
          :label="t(`${KEY}.end`)"
        >
          <div class="when">
            <input
              id="maint-end"
              class="when__input"
              :value="draft.endsAt"
              :class="{ 'is-invalid': issues.endsAt }"
              :disabled="!canManage || !ready"
              type="datetime-local"
              @input="$emit('change', 'endsAt', $event.target.value)"
            />
            <p v-if="issues.endsAt" class="when__error" role="alert">{{ issues.endsAt }}</p>
          </div>
        </SettingsRow>

        <SettingsRow
          for-id="maint-msg-ar"
          :hint="t(`${KEY}.messageHint`)"
          :index="4"
          :label="t(`${KEY}.messageAr`)"
        >
          <textarea
            id="maint-msg-ar"
            class="msg"
            :value="draft.messageAr"
            dir="rtl"
            :disabled="!canManage || !ready"
            maxlength="500"
            rows="2"
            @input="$emit('change', 'messageAr', $event.target.value)"
          ></textarea>
        </SettingsRow>

        <SettingsRow for-id="maint-msg-en" :index="5" :label="t(`${KEY}.messageEn`)">
          <textarea
            id="maint-msg-en"
            class="msg"
            :value="draft.messageEn"
            dir="ltr"
            :disabled="!canManage || !ready"
            maxlength="500"
            rows="2"
            @input="$emit('change', 'messageEn', $event.target.value)"
          ></textarea>
        </SettingsRow>
      </div>
    </transition>
  </SettingsCard>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import SettingsCard from '@/features/user-settings/ui/components/SettingsCard.vue'
import SettingsRow from '@/features/user-settings/ui/components/SettingsRow.vue'
import SettingsSegmented from '@/features/user-settings/ui/components/SettingsSegmented.vue'

const KEY = 'system.settings.maintenance'

const props = defineProps({
  state: { type: Object, required: true },
  draft: { type: Object, required: true },
  issues: { type: Object, default: () => ({}) },
  dirty: { type: Boolean, default: false },
  saving: { type: Boolean, default: false },
  revealed: { type: Boolean, default: false },
  canManage: { type: Boolean, default: false },
  /** False until the server's state has arrived; the controls wait for it. */
  ready: { type: Boolean, default: false },
})

defineEmits(['save', 'discard', 'change'])

const { t, locale } = useI18n()

const modes = computed(() => [
  { value: 'off', label: t(`${KEY}.modes.off`), icon: 'bi bi-door-open' },
  { value: 'on', label: t(`${KEY}.modes.on`), icon: 'bi bi-lock' },
  { value: 'window', label: t(`${KEY}.modes.window`), icon: 'bi bi-calendar-event' },
])

const stateKey = computed(() =>
  props.state.active ? 'active' : props.state.scheduled ? 'scheduled' : 'open',
)

const stateIcon = computed(
  () =>
    ({
      active: 'bi bi-cone-striped',
      scheduled: 'bi bi-hourglass-split',
      open: 'bi bi-check2-circle',
    })[stateKey.value],
)

function formatAt(iso) {
  if (!iso) return ''
  try {
    return new Intl.DateTimeFormat(locale.value === 'en' ? 'en-GB' : 'ar', {
      dateStyle: 'medium',
      timeStyle: 'short',
    }).format(new Date(iso))
  } catch {
    return iso
  }
}
</script>

<style scoped>
.state {
  --tone: #047857;
  --tone-soft: rgba(16, 185, 129, 0.14);

  display: flex;
  align-items: center;
  gap: 14px;
  margin: 18px 26px 6px;
  padding: 14px 16px;
  border-radius: var(--ot-r-md);
  background: var(--tone-soft);
  color: var(--tone);
}

.state--scheduled {
  --tone: #b45309;
  --tone-soft: rgba(251, 191, 36, 0.16);
}

.state.is-loading {
  --tone: var(--ot-text-muted);
  --tone-soft: var(--ot-surface-3);
}

.state.is-loading .state__ring {
  opacity: 1;
  animation: ring 1.2s var(--ot-ease-out) infinite;
}

.state--active {
  --tone: #be123c;
  --tone-soft: rgba(251, 113, 133, 0.16);
}

.state__beacon {
  position: relative;
  display: grid;
  place-items: center;
  flex: none;
  width: 38px;
  height: 38px;
  border-radius: 50%;
  background: color-mix(in srgb, var(--tone) 16%, white);
  font-size: 18px;
}

.state__ring {
  position: absolute;
  inset: -4px;
  border-radius: 50%;
  border: 2px solid color-mix(in srgb, var(--tone) 40%, transparent);
  animation: ring 2.4s var(--ot-ease-out) infinite;
}

.state--open .state__ring {
  animation: none;
  opacity: 0;
}

@keyframes ring {
  from {
    transform: scale(0.85);
    opacity: 1;
  }
  to {
    transform: scale(1.35);
    opacity: 0;
  }
}

.state__text {
  display: grid;
  gap: 2px;
  font-size: var(--ot-t-sm);
}

.state__text strong {
  font-size: var(--ot-t-base);
  font-weight: 900;
}

.more {
  display: grid;
}

.when {
  display: grid;
  gap: 4px;
}

.when__input,
.msg {
  width: 100%;
  padding: 10px 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-sm);
  background: var(--ot-surface-2);
  font: inherit;
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-fast) var(--ot-ease);
}

.when__input:focus,
.msg:focus {
  outline: none;
  border-color: var(--ot-brand-400);
  box-shadow: var(--ot-ring);
}

.when__input.is-invalid {
  border-color: var(--ot-danger);
  box-shadow: var(--ot-ring-danger);
}

.when__error {
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: #be123c;
}

.msg {
  resize: vertical;
  min-height: 60px;
  line-height: 1.6;
}

.expand-enter-active,
.expand-leave-active {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-out);
}

.expand-enter-from,
.expand-leave-to {
  opacity: 0;
  transform: translateY(-6px);
}

@media (max-width: 560px) {
  .state {
    margin: 14px 16px 4px;
  }
}
</style>
