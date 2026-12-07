<template>
  <Teleport to="body">
    <transition name="modal">
      <div
        v-if="target"
        class="sd"
        role="alertdialog"
        aria-modal="true"
        :aria-labelledby="titleId"
        @keydown.esc="cancel"
      >
        <div class="sd__scrim" aria-hidden="true" @click="cancel"></div>

        <div class="sd__card">
          <span class="sd__art" :class="{ 'is-blocked': blocked }" aria-hidden="true">
            <span class="sd__ring"></span>
            <span class="sd__ring sd__ring--late"></span>
            <i :class="blocked ? 'bi bi-journal-bookmark-fill' : 'bi bi-person-x-fill'"></i>
          </span>

          <h2 :id="titleId" class="sd__title">
            {{ blocked ? t(`${KEY}.blockedTitle`) : t(`${KEY}.title`, { name: target.name }) }}
          </h2>

          <div class="sd__person">
            <UserAvatar
              :active="target.isActive"
              :avatar="target.avatar"
              color="#d97706"
              :initials="target.initials"
              size="sm"
            />
            <span class="sd__person-name">{{ target.name }}</span>
            <code dir="ltr">{{ target.universityNumber || target.email }}</code>
          </div>

          <p class="sd__text">{{ blocked ? t(`${KEY}.blockedText`) : t(`${KEY}.text`) }}</p>

          <dl v-if="blocked" class="sd__impact">
            <div class="sd__impact-cell">
              <dt>
                <i class="bi bi-journal-check" aria-hidden="true"></i>
                {{ t(`${KEY}.graded`) }}
              </dt>
              <dd>{{ graded || target.graded }}</dd>
            </div>
            <div class="sd__impact-cell">
              <dt>
                <i class="bi bi-calendar2-week" aria-hidden="true"></i>
                {{ t(`${KEY}.seats`) }}
              </dt>
              <dd>{{ sessions || target.sessions }}</dd>
            </div>
            <div class="sd__impact-cell">
              <dt>
                <i class="bi bi-clock-history" aria-hidden="true"></i>
                {{ t(`${KEY}.completedHours`) }}
              </dt>
              <dd>{{ target.completedHours }}</dd>
            </div>
          </dl>

          <p v-else-if="target.sessions" class="sd__note">
            <i class="bi bi-info-circle" aria-hidden="true"></i>
            {{ t(`${KEY}.seatsNote`, { count: target.sessions }) }}
          </p>

          <p v-if="blocked" class="sd__advice">
            <i class="bi bi-lightbulb" aria-hidden="true"></i>
            {{ t(`${KEY}.advice`) }}
          </p>

          <p v-if="error" class="sd__error" role="alert">
            <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>
            {{ error }}
          </p>

          <div class="sd__actions">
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
import UserAvatar from '@/features/users/ui/components/UserAvatar.vue'

const KEY = 'pages.studentsManagement.deleteDialog'

const props = defineProps({
  /** The decorated student to delete; open while it is set. */
  target: { type: Object, default: null },
  /** Marks the server reported, when it refused. */
  graded: { type: Number, default: 0 },
  sessions: { type: Number, default: 0 },
  busy: { type: Boolean, default: false },
  error: { type: String, default: '' },
})

const emit = defineEmits(['confirm', 'cancel'])

const { t } = useI18n()
const titleId = `sd-${Math.random().toString(36).slice(2, 8)}`

/** A student with marks on record keeps their account. */
const blocked = computed(
  () => Boolean(props.target) && (props.target.graded > 0 || props.graded > 0),
)

function cancel() {
  if (!props.busy) emit('cancel')
}
</script>

<style scoped>
.sd {
  position: fixed;
  inset: 0;
  z-index: 1300;
  display: grid;
  place-items: center;
  padding: 20px;
}

.sd__scrim {
  position: absolute;
  inset: 0;
  background: color-mix(in srgb, #0f172a 48%, transparent);
  backdrop-filter: blur(3px);
}

.sd__card {
  position: relative;
  width: min(430px, 100%);
  padding: 26px 24px 20px;
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-xl);
  text-align: center;
}

/* ---- The mark on the record, drawn as expanding rings ---------------------------- */

.sd__art {
  position: relative;
  display: grid;
  place-items: center;
  width: 58px;
  height: 58px;
  margin: 0 auto 14px;
  border-radius: 50%;
  background: color-mix(in srgb, var(--ot-danger) 12%, transparent);
  color: #be123c;
  font-size: 22px;
}

.sd__art.is-blocked {
  background: color-mix(in srgb, var(--ot-amber) 15%, transparent);
  color: #b45309;
}

.sd__ring {
  position: absolute;
  inset: 0;
  border-radius: 50%;
  border: 2px solid currentColor;
  opacity: 0;
  animation: ripple 2.6s var(--ot-ease-out) infinite;
}

.sd__ring--late {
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

.sd__title {
  margin: 0 0 10px;
  font-size: var(--ot-t-md);
  font-weight: 900;
  color: var(--ot-text);
  overflow-wrap: anywhere;
}

.sd__person {
  display: flex;
  align-items: center;
  justify-content: center;
  flex-wrap: wrap;
  gap: 8px;
  margin-bottom: 10px;
}

.sd__person-name {
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
}

.sd__person code {
  padding: 2px 7px;
  border-radius: 6px;
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
  font-size: 0.68rem;
}

.sd__text {
  margin: 0 0 14px;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
  line-height: 1.6;
}

.sd__impact {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 8px;
  margin: 0 0 12px;
  padding: 12px;
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface-2);
}

.sd__impact-cell dt {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 5px;
  font-size: 0.62rem;
  font-weight: 700;
  color: var(--ot-text-faint);
}

.sd__impact-cell dt i {
  font-size: 10px;
}

.sd__impact-cell dd {
  margin: 3px 0 0;
  font-size: var(--ot-t-md);
  font-weight: 900;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.sd__note,
.sd__advice {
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

.sd__note {
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
}

.sd__advice {
  background: color-mix(in srgb, var(--ot-amber) 12%, transparent);
  color: #92400e;
}

.sd__note i,
.sd__advice i {
  margin-top: 2px;
  font-size: 12px;
}

.sd__error {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 7px;
  margin: 0 0 12px;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: #be123c;
}

.sd__actions {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
}

/* ---- Motion ------------------------------------------------------------------------ */

.modal-enter-active .sd__card,
.modal-leave-active .sd__card {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.modal-enter-active .sd__scrim,
.modal-leave-active .sd__scrim {
  transition: opacity var(--ot-d-base) var(--ot-ease);
}

.modal-enter-from .sd__card,
.modal-leave-to .sd__card {
  opacity: 0;
  transform: scale(0.94) translateY(10px);
}

.modal-enter-from .sd__scrim,
.modal-leave-to .sd__scrim {
  opacity: 0;
}

@media (prefers-reduced-motion: reduce) {
  .sd__ring {
    animation: none;
  }
}
</style>
