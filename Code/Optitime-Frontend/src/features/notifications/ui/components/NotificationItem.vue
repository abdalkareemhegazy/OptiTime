<template>
  <li
    class="nrow"
    :class="[`tone-${view.tone}`, { 'is-unread': !notification.is_read, 'is-fresh': fresh }]"
    :style="{ '--i': index }"
  >
    <span class="nrow__dot" aria-hidden="true"></span>

    <button type="button" class="nrow__main" @click="$emit('open')">
      <span class="nrow__icon" aria-hidden="true">
        <i :class="view.icon"></i>
      </span>

      <span class="nrow__body">
        <span class="nrow__top">
          <span class="nrow__type">{{ view.typeLabel }}</span>
          <time class="nrow__time" :datetime="notification.created_at" :title="fullTime">{{
            relative
          }}</time>
        </span>

        <span class="nrow__title">{{ view.title }}</span>
        <span v-if="view.message" class="nrow__message">{{ view.message }}</span>

        <span v-if="view.details.length" class="nrow__details">
          <span v-for="detail in view.details" :key="detail.key" class="nrow__detail">
            <i :class="detail.icon" aria-hidden="true"></i>
            <span class="visually-hidden">{{ detail.label }}:</span>
            {{ detail.value }}
          </span>
        </span>

        <span v-if="view.route" class="nrow__open">
          {{ t('pages.notifications.actions.open') }}
          <i class="bi bi-arrow-right nrow__arrow" aria-hidden="true"></i>
        </span>
      </span>
    </button>

    <div v-if="canUpdate" class="nrow__actions">
      <button
        v-if="!notification.is_read"
        type="button"
        class="nrow__act"
        :aria-label="t('pages.notifications.actions.markAsRead')"
        :title="t('pages.notifications.actions.markAsRead')"
        @click="$emit('read')"
      >
        <i class="bi bi-check2" aria-hidden="true"></i>
      </button>
      <button
        type="button"
        class="nrow__act nrow__act--danger"
        :aria-label="t('pages.notifications.actions.delete')"
        :title="t('pages.notifications.actions.delete')"
        @click="$emit('delete')"
      >
        <i class="bi bi-trash3" aria-hidden="true"></i>
      </button>
    </div>
  </li>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { fullDateTime, relativeTime } from '@/features/notifications/lib/notificationTime'

const props = defineProps({
  notification: { type: Object, required: true },
  /** Output of presentNotification() */
  view: { type: Object, required: true },
  index: { type: Number, default: 0 },
  /** Arrived while the page was open: plays the highlight once. */
  fresh: { type: Boolean, default: false },
  canUpdate: { type: Boolean, default: true },
  /** Ticking clock from the page so relative times stay current. */
  now: { type: Number, default: () => Date.now() },
})

defineEmits(['open', 'read', 'delete'])

const { t, locale } = useI18n()

const relative = computed(() =>
  relativeTime(props.notification.created_at, locale.value, props.now),
)
const fullTime = computed(() => fullDateTime(props.notification.created_at, locale.value))
</script>

<style scoped>
.nrow {
  --tone: var(--ot-brand-500);
  --tone-ink: color-mix(in srgb, var(--tone) 72%, #0b0d24);

  position: relative;
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  align-items: start;
  border-top: 1px solid var(--ot-border-soft);
  overflow: hidden;
  transition: background var(--ot-d-slow) var(--ot-ease);
  animation: nrow-in 560ms var(--ot-ease-out) both;
  animation-delay: calc(var(--i) * 45ms);
}

.nrow:first-child {
  border-top: none;
}

@keyframes nrow-in {
  0% {
    opacity: 0;
    transform: translateY(12px);
  }
  100% {
    opacity: 1;
    transform: none;
  }
}

.tone-brand {
  --tone: var(--ot-brand-500);
}
.tone-violet {
  --tone: var(--ot-violet);
}
.tone-amber {
  --tone: var(--ot-amber);
}
.tone-emerald {
  --tone: var(--ot-emerald);
}
.tone-cyan {
  --tone: var(--ot-cyan);
}
.tone-pink {
  --tone: var(--ot-pink);
}
.tone-danger {
  --tone: var(--ot-danger);
}

.nrow:hover {
  background: color-mix(in srgb, var(--ot-surface-3) 55%, transparent);
}

.nrow.is-unread {
  background: color-mix(in srgb, var(--ot-brand-500) 4%, var(--ot-surface));
}

.nrow.is-unread:hover {
  background: color-mix(in srgb, var(--ot-brand-500) 7%, var(--ot-surface));
}

/* ---- Unread dot: collapses away when read ------------------------------- */

.nrow__dot {
  position: absolute;
  top: 36px;
  inset-inline-start: 10px;
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: linear-gradient(140deg, var(--ot-brand-400), var(--ot-brand-700));
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--ot-brand-500) 18%, transparent);
  transform: scale(0);
  opacity: 0;
  transition:
    transform var(--ot-d-slow) var(--ot-ease-spring),
    opacity var(--ot-d-base) var(--ot-ease);
  /* Cascades when many rows are marked read at once. */
  transition-delay: calc(var(--i) * 35ms);
}

.nrow.is-unread .nrow__dot {
  transform: scale(1);
  opacity: 1;
}

/* ---- Main (clickable) area ------------------------------------------------ */

.nrow__main {
  display: flex;
  align-items: flex-start;
  gap: 14px;
  width: 100%;
  min-width: 0;
  padding: 18px 12px 18px 26px;
  padding-inline: 26px 12px;
  border: none;
  background: transparent;
  font: inherit;
  color: inherit;
  text-align: start;
  cursor: pointer;
}

.nrow__main:focus-visible {
  outline: none;
  box-shadow: inset 0 0 0 2px var(--ot-brand-400);
}

.nrow__icon {
  position: relative;
  display: grid;
  place-items: center;
  width: 42px;
  height: 42px;
  flex-shrink: 0;
  border-radius: 50%;
  background: color-mix(in srgb, var(--tone) 14%, transparent);
  color: var(--tone-ink);
  font-size: 17px;
  transition: transform var(--ot-d-slow) var(--ot-ease-spring);
}

.nrow:hover .nrow__icon {
  transform: scale(1.06) rotate(-6deg);
}

.nrow__body {
  display: grid;
  gap: 4px;
  min-width: 0;
  flex: 1;
}

.nrow__top {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 10px;
}

.nrow__type {
  font-size: 0.64rem;
  font-weight: 800;
  letter-spacing: 0.12em;
  text-transform: uppercase;
  color: var(--tone-ink);
}

.nrow__time {
  flex-shrink: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-faint);
  white-space: nowrap;
}

.nrow__title {
  font-size: var(--ot-t-sm);
  font-weight: 600;
  line-height: var(--ot-lh-snug);
  color: var(--ot-text);
}

.nrow.is-unread .nrow__title {
  font-weight: 800;
}

.nrow__message {
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}

.nrow__details {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 16px;
  margin-top: 4px;
}

.nrow__detail {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
}

.nrow__detail i {
  color: var(--tone-ink);
  font-size: 13px;
}

.nrow__open {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  justify-self: start;
  margin-top: 6px;
  font-size: var(--ot-t-xs);
  font-weight: 800;
  color: var(--ot-brand-600);
}

.nrow__arrow {
  transition: transform var(--ot-d-base) var(--ot-ease-spring);
}

html[dir='rtl'] .nrow__arrow {
  transform: scaleX(-1);
}

.nrow__main:hover .nrow__arrow {
  transform: translateX(4px);
}

html[dir='rtl'] .nrow__main:hover .nrow__arrow {
  transform: scaleX(-1) translateX(4px);
}

/* ---- Actions: revealed on hover or keyboard focus -------------------------- */

.nrow__actions {
  display: flex;
  gap: 4px;
  padding: 16px 18px 0 0;
  padding-inline: 0 18px;
  opacity: 0;
  transform: translateY(-4px);
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-out);
}

.nrow:hover .nrow__actions,
.nrow:focus-within .nrow__actions {
  opacity: 1;
  transform: none;
}

.nrow__act {
  display: grid;
  place-items: center;
  width: 34px;
  height: 34px;
  border: 1px solid var(--ot-border);
  border-radius: 10px;
  background: var(--ot-surface);
  color: var(--ot-text-muted);
  font-size: 15px;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease),
    border-color var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.nrow__act:hover {
  border-color: var(--ot-brand-300);
  color: var(--ot-brand-700);
  transform: translateY(-1px);
}

.nrow__act--danger:hover {
  border-color: color-mix(in srgb, var(--ot-danger) 50%, transparent);
  background: color-mix(in srgb, var(--ot-danger) 8%, var(--ot-surface));
  color: #be123c;
}

.nrow__act:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

/* ---- Fresh arrival: a light sweep and a ring of the icon ------------------- */

.nrow.is-fresh::after {
  content: '';
  position: absolute;
  inset: 0;
  pointer-events: none;
  background: linear-gradient(
    100deg,
    transparent 20%,
    color-mix(in srgb, var(--ot-brand-500) 16%, transparent) 50%,
    transparent 80%
  );
  animation: sweep 1.6s var(--ot-ease-out) 2;
}

@keyframes sweep {
  0% {
    transform: translateX(-100%);
  }
  100% {
    transform: translateX(100%);
  }
}

.nrow.is-fresh .nrow__icon {
  animation: ring 1.1s var(--ot-ease) 2;
}

@keyframes ring {
  0%,
  100% {
    transform: rotate(0);
  }
  15% {
    transform: rotate(14deg) scale(1.1);
  }
  30% {
    transform: rotate(-12deg) scale(1.1);
  }
  45% {
    transform: rotate(8deg);
  }
  60% {
    transform: rotate(-5deg);
  }
  75% {
    transform: rotate(2deg);
  }
}

/* Touch screens have no hover, so actions stay visible. */
@media (hover: none) {
  .nrow__actions {
    opacity: 1;
    transform: none;
  }

  .nrow__act {
    width: 40px;
    height: 40px;
  }
}

@media (max-width: 560px) {
  .nrow {
    grid-template-columns: minmax(0, 1fr);
  }

  .nrow__main {
    padding-inline: 24px 16px;
  }

  .nrow__actions {
    justify-content: flex-end;
    padding: 0 16px 14px;
    margin-top: -8px;
  }

  .nrow__icon {
    width: 38px;
    height: 38px;
    font-size: 15px;
  }
}
</style>
