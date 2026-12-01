<template>
  <Teleport to="body">
    <transition name="modal">
      <div
        v-if="target"
        class="ud"
        role="alertdialog"
        aria-modal="true"
        :aria-labelledby="titleId"
        @keydown.esc="cancel"
      >
        <div class="ud__scrim" aria-hidden="true" @click="cancel"></div>

        <div class="ud__card" :style="{ '--tone': target.roleColor }">
          <span class="ud__art" :class="{ 'is-blocked': blocked }" aria-hidden="true">
            <span class="ud__ring"></span>
            <span class="ud__ring ud__ring--late"></span>
            <i :class="blocked ? 'bi bi-shield-exclamation' : 'bi bi-person-x-fill'"></i>
          </span>

          <h2 :id="titleId" class="ud__title">
            {{ blocked ? t(`${KEY}.blockedTitle`) : t(`${KEY}.title`, { name: target.name }) }}
          </h2>

          <div class="ud__person">
            <UserAvatar
              :active="target.isActive"
              :avatar="target.avatar"
              :color="target.roleColor"
              :initials="target.initials"
              size="sm"
            />
            <span class="ud__person-name">{{ target.name }}</span>
            <code dir="ltr">{{ target.email }}</code>
          </div>

          <p class="ud__text">{{ reason }}</p>

          <dl v-if="blockedBy === 'teaching'" class="ud__impact">
            <div class="ud__impact-cell">
              <dt>
                <i class="bi bi-easel" aria-hidden="true"></i>
                {{ t(`${KEY}.sections`) }}
              </dt>
              <dd>{{ target.teaching }}</dd>
            </div>
            <div v-if="sessions" class="ud__impact-cell">
              <dt>
                <i class="bi bi-calendar2-week" aria-hidden="true"></i>
                {{ t(`${KEY}.lectures`) }}
              </dt>
              <dd>{{ sessions }}</dd>
            </div>
          </dl>

          <p v-if="blocked" class="ud__advice">
            <i class="bi bi-info-circle" aria-hidden="true"></i>
            {{ t(`${KEY}.advice.${blockedBy}`) }}
          </p>

          <p v-if="error" class="ud__error" role="alert">
            <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>
            {{ error }}
          </p>

          <div class="ud__actions">
            <AppActionButton ref="cancelRef" :disabled="busy" variant="quiet" @click="cancel">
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
import { computed, nextTick, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppActionButton from '@/components/common/AppActionButton.vue'
import UserAvatar from '@/features/users/ui/components/UserAvatar.vue'

const KEY = 'pages.usersManagement.deleteDialog'

const props = defineProps({
  /** The decorated account to delete; open while it is set. */
  target: { type: Object, default: null },
  /** Timetable sessions the server reported, when it refused. */
  sessions: { type: Number, default: 0 },
  busy: { type: Boolean, default: false },
  error: { type: String, default: '' },
})

const emit = defineEmits(['confirm', 'cancel'])

const { t } = useI18n()
const titleId = `ud-${Math.random().toString(36).slice(2, 8)}`
const cancelRef = ref(null)

/** The founding account, your own, and one that still teaches are never deleted here. */
const blockedBy = computed(() => {
  if (!props.target) return ''
  if (props.target.isProtected) return 'protected'
  if (props.target.isSelf) return 'self'
  if (props.target.teaching > 0) return 'teaching'
  return ''
})

const blocked = computed(() => Boolean(blockedBy.value))
const reason = computed(() =>
  blocked.value ? t(`${KEY}.blocked.${blockedBy.value}`) : t(`${KEY}.text`),
)

function cancel() {
  if (!props.busy) emit('cancel')
}

// Focus starts on the safe choice.
watch(
  () => props.target,
  (target) => {
    if (target) nextTick(() => cancelRef.value?.$el?.focus?.())
  },
)
</script>

<style scoped>
.ud {
  position: fixed;
  inset: 0;
  z-index: 100;
  display: grid;
  place-items: center;
  padding: 20px;
}

.ud__scrim {
  position: absolute;
  inset: 0;
  background: rgba(12, 14, 38, 0.42);
  backdrop-filter: blur(6px);
  -webkit-backdrop-filter: blur(6px);
}

.ud__card {
  position: relative;
  display: grid;
  justify-items: center;
  gap: 12px;
  width: min(450px, 100%);
  padding: 30px 26px 22px;
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  box-shadow: var(--ot-shadow-xl);
  text-align: center;
}

.ud__art {
  position: relative;
  display: grid;
  place-items: center;
  width: 72px;
  height: 72px;
  margin-bottom: 4px;
  border-radius: 50%;
  background: linear-gradient(140deg, #fb7185, #e11d48);
  color: #fff;
  font-size: 28px;
  box-shadow: 0 16px 32px -12px rgba(225, 29, 72, 0.55);
}

.ud__art.is-blocked {
  background: linear-gradient(140deg, #fbbf24, #d97706);
  box-shadow: 0 16px 32px -12px rgba(217, 119, 6, 0.5);
}

.ud__ring {
  position: absolute;
  inset: 0;
  border-radius: 50%;
  border: 2px solid rgba(251, 113, 133, 0.5);
  animation: ring 2.4s var(--ot-ease-out) infinite;
}

.ud__art.is-blocked .ud__ring {
  border-color: rgba(251, 191, 36, 0.55);
}

.ud__ring--late {
  animation-delay: 1.2s;
}

@keyframes ring {
  0% {
    transform: scale(1);
    opacity: 0.8;
  }
  100% {
    transform: scale(1.65);
    opacity: 0;
  }
}

.ud__title {
  margin: 0;
  font-size: var(--ot-t-lg);
  font-weight: 800;
  letter-spacing: -0.02em;
  line-height: var(--ot-lh-snug);
  color: var(--ot-text);
}

.ud__person {
  display: inline-flex;
  align-items: center;
  gap: 9px;
  max-width: 100%;
  padding-inline: 6px 12px;
  padding-block: 6px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--tone) 8%, var(--ot-surface-2));
  border: 1px solid color-mix(in srgb, var(--tone) 20%, var(--ot-border));
}

.ud__person-name {
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.ud__person code {
  font-size: 0.7rem;
  font-weight: 700;
  color: var(--ot-text-muted);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  max-width: 180px;
}

.ud__text {
  max-width: 370px;
  margin: 0;
  font-size: var(--ot-t-sm);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}

.ud__impact {
  display: grid;
  grid-auto-flow: column;
  grid-auto-columns: minmax(0, 1fr);
  width: 100%;
  margin: 4px 0 0;
  border-radius: var(--ot-r-md);
  border: 1px solid color-mix(in srgb, var(--ot-amber) 45%, var(--ot-border));
  background: color-mix(in srgb, var(--ot-amber) 7%, transparent);
  overflow: hidden;
}

.ud__impact-cell {
  display: grid;
  gap: 3px;
  padding: 11px 8px;
  border-inline-start: 1px solid var(--ot-border-soft);
}

.ud__impact-cell:first-child {
  border-inline-start: none;
}

.ud__impact dt {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 5px;
  font-size: 0.62rem;
  font-weight: 800;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: var(--ot-text-faint);
}

.ud__impact dd {
  margin: 0;
  font-size: 1.2rem;
  font-weight: 800;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.ud__advice,
.ud__error {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  padding: 9px 12px;
  border-radius: 10px;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  text-align: start;
}

.ud__advice {
  background: var(--ot-surface-2);
  color: var(--ot-text-muted);
}

.ud__error {
  background: color-mix(in srgb, var(--ot-danger) 9%, var(--ot-surface));
  color: #9f1239;
}

.ud__actions {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
  width: 100%;
  margin-top: 8px;
}

.modal-enter-active,
.modal-leave-active {
  transition: opacity var(--ot-d-base) var(--ot-ease);
}

.modal-enter-active .ud__card {
  transition: transform var(--ot-d-slow) var(--ot-ease-spring);
}

.modal-leave-active .ud__card {
  transition: transform var(--ot-d-base) var(--ot-ease);
}

.modal-enter-from,
.modal-leave-to {
  opacity: 0;
}

.modal-enter-from .ud__card,
.modal-leave-to .ud__card {
  transform: translateY(18px) scale(0.95);
}
</style>
