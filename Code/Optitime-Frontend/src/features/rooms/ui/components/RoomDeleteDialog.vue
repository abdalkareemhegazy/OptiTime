<template>
  <Teleport to="body">
    <transition name="modal">
      <div
        v-if="target"
        class="rdd"
        role="alertdialog"
        aria-modal="true"
        :aria-labelledby="titleId"
        @keydown.esc="cancel"
      >
        <div class="rdd__scrim" aria-hidden="true" @click="cancel"></div>

        <div class="rdd__card">
          <span class="rdd__art" :class="{ 'is-blocked': blocked }" aria-hidden="true">
            <span class="rdd__ring"></span>
            <span class="rdd__ring rdd__ring--late"></span>
            <i :class="blocked ? 'bi bi-calendar2-week-fill' : 'bi bi-door-closed-fill'"></i>
          </span>

          <h2 :id="titleId" class="rdd__title">
            {{ blocked ? t(`${KEY}.blockedTitle`) : t(`${KEY}.title`, { name: target.name }) }}
          </h2>

          <div class="rdd__thing">
            <span class="rdd__thing-icon"><i :class="target.typeIcon" aria-hidden="true"></i></span>
            <span class="rdd__thing-name">{{ target.name }}</span>
            <code>{{ t(`${PAGE}.types.${target.type}`) }}</code>
          </div>

          <p class="rdd__text">{{ blocked ? t(`${KEY}.blockedText`) : t(`${KEY}.text`) }}</p>

          <dl v-if="blocked" class="rdd__impact">
            <div class="rdd__impact-cell">
              <dt>
                <i class="bi bi-calendar2-week" aria-hidden="true"></i>
                {{ t(`${KEY}.lectures`) }}
              </dt>
              <dd>{{ sessions || target.sessions }}</dd>
            </div>
            <div class="rdd__impact-cell">
              <dt>
                <i class="bi bi-people" aria-hidden="true"></i>
                {{ t(`${KEY}.seats`) }}
              </dt>
              <dd>{{ target.capacity }}</dd>
            </div>
            <div class="rdd__impact-cell">
              <dt>
                <i class="bi bi-box-seam" aria-hidden="true"></i>
                {{ t(`${KEY}.kit`) }}
              </dt>
              <dd>{{ target.resourceIds.length }}</dd>
            </div>
          </dl>

          <p v-else-if="target.resourceIds.length" class="rdd__note">
            <i class="bi bi-info-circle" aria-hidden="true"></i>
            {{ t(`${KEY}.kitNote`, { count: target.resourceIds.length }) }}
          </p>

          <p v-if="blocked" class="rdd__advice">
            <i class="bi bi-lightbulb" aria-hidden="true"></i>
            {{ t(`${KEY}.advice`) }}
          </p>

          <p v-if="error" class="rdd__error" role="alert">
            <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>
            {{ error }}
          </p>

          <div class="rdd__actions">
            <AppActionButton :disabled="busy" variant="quiet" @click="cancel">
              {{ blocked ? t(`${KEY}.close`) : t(`${KEY}.cancel`) }}
            </AppActionButton>
            <AppActionButton
              v-if="!blocked"
              icon="bi bi-trash3"
              :loading="busy"
              variant="danger"
              @click="$emit('confirm')"
            >
              {{ busy ? t(`${KEY}.deleting`) : t(`${KEY}.confirm`) }}
            </AppActionButton>
          </div>
        </div>
      </div>
    </transition>
  </Teleport>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppActionButton from '@/components/common/AppActionButton.vue'

const PAGE = 'pages.roomsManagement'
const KEY = 'pages.roomsManagement.deleteDialog'

const props = defineProps({
  /** The decorated room to delete; open while it is set. */
  target: { type: Object, default: null },
  /** Lectures the server reported, when it refused. */
  sessions: { type: Number, default: 0 },
  busy: { type: Boolean, default: false },
  error: { type: String, default: '' },
})

const emit = defineEmits(['confirm', 'cancel'])

const { t } = useI18n()
const titleId = `rdd-${Math.random().toString(36).slice(2, 8)}`

/** A room holding lectures keeps them; deleting it would erase the timetable. */
const blocked = computed(
  () => Boolean(props.target) && (props.target.sessions > 0 || props.sessions > 0),
)

function cancel() {
  if (!props.busy) emit('cancel')
}
</script>

<style scoped>
.rdd {
  position: fixed;
  inset: 0;
  z-index: 1300;
  display: grid;
  place-items: center;
  padding: 20px;
}

.rdd__scrim {
  position: absolute;
  inset: 0;
  background: color-mix(in srgb, #0f172a 48%, transparent);
  backdrop-filter: blur(3px);
}

.rdd__card {
  position: relative;
  width: min(430px, 100%);
  padding: 26px 24px 20px;
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-xl);
  text-align: center;
}

.rdd__art {
  position: relative;
  display: grid;
  place-items: center;
  width: 58px;
  height: 58px;
  margin: 0 auto 14px;
  border-radius: 50%;
  background: color-mix(in srgb, var(--ot-danger) 12%, transparent);
  color: #be123c;
  font-size: 21px;
}

.rdd__art.is-blocked {
  background: color-mix(in srgb, var(--ot-brand-500) 13%, transparent);
  color: var(--ot-brand-700);
}

.rdd__ring {
  position: absolute;
  inset: 0;
  border-radius: 50%;
  border: 2px solid currentColor;
  opacity: 0;
  animation: ripple 2.6s var(--ot-ease-out) infinite;
}

.rdd__ring--late {
  animation-delay: 1.3s;
}

@keyframes ripple {
  0% {
    opacity: 0.5;
    transform: scale(1);
  }
  70% {
    opacity: 0;
    transform: scale(1.6);
  }
  100% {
    opacity: 0;
  }
}

.rdd__title {
  margin: 0 0 10px;
  font-size: var(--ot-t-md);
  font-weight: 900;
  color: var(--ot-text);
  overflow-wrap: anywhere;
}

.rdd__thing {
  display: flex;
  align-items: center;
  justify-content: center;
  flex-wrap: wrap;
  gap: 8px;
  margin-bottom: 10px;
}

.rdd__thing-icon {
  display: grid;
  place-items: center;
  width: 26px;
  height: 26px;
  border-radius: 7px;
  background: color-mix(in srgb, var(--ot-brand-500) 12%, transparent);
  color: var(--ot-brand-700);
  font-size: 12px;
}

.rdd__thing-name {
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
}

.rdd__thing code {
  padding: 2px 7px;
  border-radius: 6px;
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
  font-size: 0.68rem;
}

.rdd__text {
  margin: 0 0 14px;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
  line-height: 1.6;
}

.rdd__impact {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 8px;
  margin: 0 0 12px;
  padding: 12px;
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface-2);
}

.rdd__impact-cell dt {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 5px;
  font-size: 0.62rem;
  font-weight: 700;
  color: var(--ot-text-faint);
}

.rdd__impact-cell dt i {
  font-size: 10px;
}

.rdd__impact-cell dd {
  margin: 3px 0 0;
  font-size: var(--ot-t-md);
  font-weight: 900;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.rdd__note,
.rdd__advice {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  margin: 0 0 12px;
  padding: 9px 12px;
  border-radius: var(--ot-r-md);
  font-size: var(--ot-t-xs);
  font-weight: 700;
  text-align: start;
  line-height: 1.5;
}

.rdd__note {
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
}

.rdd__advice {
  background: color-mix(in srgb, var(--ot-brand-500) 10%, transparent);
  color: var(--ot-brand-700);
}

.rdd__note i,
.rdd__advice i {
  margin-top: 2px;
  font-size: 12px;
}

.rdd__error {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 7px;
  margin: 0 0 12px;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: #be123c;
}

.rdd__actions {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
}

.modal-enter-active .rdd__card,
.modal-leave-active .rdd__card {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.modal-enter-active .rdd__scrim,
.modal-leave-active .rdd__scrim {
  transition: opacity var(--ot-d-base) var(--ot-ease);
}

.modal-enter-from .rdd__card,
.modal-leave-to .rdd__card {
  opacity: 0;
  transform: scale(0.94) translateY(10px);
}

.modal-enter-from .rdd__scrim,
.modal-leave-to .rdd__scrim {
  opacity: 0;
}

@media (prefers-reduced-motion: reduce) {
  .rdd__ring {
    animation: none;
  }
}
</style>
