<template>
  <Teleport to="body">
    <transition name="modal">
      <div
        v-if="open"
        class="pd"
        role="dialog"
        aria-modal="true"
        :aria-labelledby="titleId"
        @keydown.esc="cancel"
      >
        <div class="pd__scrim" aria-hidden="true" @click="cancel"></div>

        <div class="pd__card">
          <span class="pd__art" aria-hidden="true">
            <span class="pd__ring"></span>
            <span class="pd__ring pd__ring--late"></span>
            <i class="bi bi-send-fill pd__plane"></i>
          </span>

          <h2 :id="titleId" class="pd__title">
            {{ t('pages.coordinatorWeeklySchedule.publishDialog.title') }}
          </h2>
          <p class="pd__text">{{ t('pages.coordinatorWeeklySchedule.publishDialog.text') }}</p>

          <dl class="pd__stats">
            <div
              v-for="(stat, index) in stats"
              :key="stat.key"
              class="pd__stat"
              :style="{ '--k': index }"
            >
              <dt>{{ stat.label }}</dt>
              <dd><AppCountUp :delay="200 + index * 90" :value="stat.value" /></dd>
            </div>
          </dl>

          <!-- What the week covers, and what it does not yet. -->
          <ul v-if="notes.length" class="pd__notes">
            <li v-for="note in notes" :key="note.text" :class="`is-${note.tone}`">
              <i :class="NOTE_ICONS[note.tone] || NOTE_ICONS.warn" aria-hidden="true"></i>
              {{ note.text }}
            </li>
          </ul>
          <!-- Why the last attempt was refused, where the next attempt is made. -->
          <div v-if="problem" class="pd__problem" role="alert">
            <p class="pd__problem-title">
              <i class="bi bi-x-octagon-fill" aria-hidden="true"></i>
              {{ problem.title }}
            </p>
            <ul v-if="problem.reasons.length" class="pd__problem-list">
              <li v-for="reason in problem.reasons" :key="reason">{{ reason }}</li>
            </ul>
          </div>
          <p v-if="conflicts" class="pd__blocked">
            <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
            {{ t('pages.coordinatorWeeklySchedule.publishDialog.blocked') }}
          </p>

          <div class="pd__actions">
            <AppActionButton :disabled="busy" variant="quiet" @click="cancel">
              {{ t('pages.coordinatorWeeklySchedule.publishDialog.cancel') }}
            </AppActionButton>
            <AppActionButton
              ref="confirmRef"
              :disabled="blocked"
              icon="bi bi-send-check"
              :loading="busy"
              variant="primary"
              @click="$emit('confirm')"
            >
              {{
                busy
                  ? t('pages.coordinatorWeeklySchedule.actions.publishing')
                  : t('pages.coordinatorWeeklySchedule.publishDialog.confirm')
              }}
            </AppActionButton>
          </div>
        </div>
      </div>
    </transition>
  </Teleport>
</template>

<script setup>
import { nextTick, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppActionButton from '@/components/common/AppActionButton.vue'
import AppCountUp from '@/components/common/AppCountUp.vue'

const props = defineProps({
  open: { type: Boolean, default: false },
  /** [{ key, label, value }] */
  stats: { type: Array, default: () => [] },
  busy: { type: Boolean, default: false },
  blocked: { type: Boolean, default: false },
  /** The board still has clashes — the one blocker that has no note of its own. */
  conflicts: { type: Boolean, default: false },
  /** [{ tone: 'ok' | 'warn' | 'bad', text }] — what the week covers, and what to know first. */
  notes: { type: Array, default: () => [] },
  /** Why the last attempt was refused: { title, reasons: [] }, already in words. */
  problem: { type: Object, default: null },
})

const emit = defineEmits(['confirm', 'cancel'])

const NOTE_ICONS = {
  ok: 'bi bi-check2-circle',
  warn: 'bi bi-info-circle',
  bad: 'bi bi-exclamation-octagon',
}

const { t } = useI18n()
const titleId = `publish-${Math.random().toString(36).slice(2, 8)}`
const confirmRef = ref(null)

function cancel() {
  if (!props.busy) emit('cancel')
}

// Focus lands on the primary action so Enter confirms and Esc cancels.
watch(
  () => props.open,
  (open) => {
    if (open) nextTick(() => confirmRef.value?.$el?.focus?.())
  },
)
</script>

<style scoped>
.pd__problem-title {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  margin: 0;
}

.pd__problem-list {
  display: grid;
  gap: 3px;
  margin: 0;
  padding-inline-start: 26px;
  font-weight: 600;
}

.pd__notes {
  display: grid;
  gap: 6px;
  justify-self: stretch;
  width: 100%;
  margin: 0;
  padding: 0;
  list-style: none;
  text-align: start;
}

.pd__notes li {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  padding: 8px 12px;
  border-radius: var(--ot-r-md);
  font-size: 0.8rem;
  line-height: 1.6;
}

.pd__notes li.is-ok {
  background: color-mix(in srgb, #10b981 10%, transparent);
  color: #065f46;
}

.pd__notes li.is-warn {
  background: color-mix(in srgb, #f59e0b 12%, transparent);
  color: #92400e;
}

.pd__notes li.is-bad {
  background: #fff1f2;
  color: #9f1239;
}

.pd__problem {
  display: grid;
  gap: 6px;
  justify-self: stretch;
  box-sizing: border-box;
  width: 100%;
  margin: 0;
  padding: 10px 12px;
  border-radius: var(--ot-r-md);
  background: #fff1f2;
  color: #9f1239;
  font-size: 0.82rem;
  font-weight: 700;
  line-height: 1.6;
  text-align: start;
}

.pd {
  position: fixed;
  inset: 0;
  z-index: 90;
  display: grid;
  place-items: center;
  padding: 20px;
}

.pd__scrim {
  position: absolute;
  inset: 0;
  background: rgba(12, 14, 38, 0.42);
  backdrop-filter: blur(6px);
  -webkit-backdrop-filter: blur(6px);
}

.pd__card {
  position: relative;
  display: grid;
  justify-items: center;
  gap: 10px;
  width: min(440px, 100%);
  padding: 30px 26px 22px;
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  box-shadow: var(--ot-shadow-xl);
  text-align: center;
}

.pd__art {
  position: relative;
  display: grid;
  place-items: center;
  width: 76px;
  height: 76px;
  margin-bottom: 6px;
  border-radius: 50%;
  background: linear-gradient(140deg, var(--ot-brand-500), var(--ot-violet));
  color: #fff;
  box-shadow: 0 16px 34px -12px rgba(76, 64, 196, 0.6);
}

.pd__ring {
  position: absolute;
  inset: 0;
  border-radius: 50%;
  border: 2px solid color-mix(in srgb, var(--ot-brand-500) 50%, transparent);
  animation: ring 2.4s var(--ot-ease-out) infinite;
}

.pd__ring--late {
  animation-delay: 1.2s;
}

@keyframes ring {
  0% {
    transform: scale(1);
    opacity: 0.8;
  }
  100% {
    transform: scale(1.7);
    opacity: 0;
  }
}

.pd__plane {
  font-size: 30px;
  animation: fly 2.4s var(--ot-ease) infinite;
}

html[dir='rtl'] .pd__plane {
  transform: scaleX(-1);
}

@keyframes fly {
  0%,
  100% {
    translate: 0 0;
  }
  50% {
    translate: 3px -4px;
  }
}

.pd__title {
  margin: 0;
  font-size: var(--ot-t-lg, 1.25rem);
  font-weight: 800;
  letter-spacing: -0.02em;
  color: var(--ot-text);
}

.pd__text {
  max-width: 340px;
  margin: 0;
  font-size: var(--ot-t-sm);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}

.pd__stats {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  width: 100%;
  margin: 8px 0 0;
  border-radius: var(--ot-r-md);
  border: 1px solid var(--ot-border);
  overflow: hidden;
}

.pd__stat {
  display: grid;
  gap: 2px;
  padding: 12px 8px;
  border-inline-start: 1px solid var(--ot-border-soft);
}

.pd__stat:first-child {
  border-inline-start: none;
}

.pd__stat dt {
  font-size: 0.62rem;
  font-weight: 800;
  letter-spacing: 0.1em;
  text-transform: uppercase;
  color: var(--ot-text-faint);
}

.pd__stat dd {
  margin: 0;
  font-size: 1.3rem;
  font-weight: 800;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.pd__blocked {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 4px 0 0;
  padding: 9px 12px;
  border-radius: 10px;
  background: color-mix(in srgb, var(--ot-danger) 9%, var(--ot-surface));
  color: #9f1239;
  font-size: var(--ot-t-xs);
  font-weight: 700;
}

.pd__actions {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
  width: 100%;
  margin-top: 10px;
}

.modal-enter-active,
.modal-leave-active {
  transition: opacity var(--ot-d-base) var(--ot-ease);
}

.modal-enter-active .pd__card {
  transition: transform var(--ot-d-slow) var(--ot-ease-spring);
}

.modal-leave-active .pd__card {
  transition: transform var(--ot-d-base) var(--ot-ease);
}

.modal-enter-from,
.modal-leave-to {
  opacity: 0;
}

.modal-enter-from .pd__card,
.modal-leave-to .pd__card {
  transform: translateY(18px) scale(0.95);
}
</style>
