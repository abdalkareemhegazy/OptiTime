<template>
  <Teleport to="body">
    <transition name="modal">
      <div
        v-if="view"
        class="dd"
        role="alertdialog"
        aria-modal="true"
        :aria-labelledby="titleId"
        @keydown.esc="cancel"
      >
        <div class="dd__scrim" aria-hidden="true" @click="cancel"></div>

        <div class="dd__card" :style="{ '--role': view.color }">
          <span class="dd__art" aria-hidden="true">
            <span class="dd__ring"></span>
            <span class="dd__ring dd__ring--late"></span>
            <i :class="blocked ? 'bi bi-shield-lock-fill' : 'bi bi-trash3-fill'"></i>
          </span>

          <h2 :id="titleId" class="dd__title">
            {{ blocked ? t(`${KEY}.blockedTitle`) : t(`${KEY}.title`, { role: view.name }) }}
          </h2>

          <div class="dd__role">
            <RoleEmblem :color="view.color" :icon="view.icon" :initials="view.initials" size="sm" />
            <span class="dd__role-name">{{ view.name }}</span>
            <code dir="ltr">{{ view.role.code }}</code>
          </div>

          <p class="dd__text">
            <template v-if="view.deleteBlock === 'system'">{{
              t(`${KEY}.blockedSystem`)
            }}</template>
            <template v-else-if="view.deleteBlock === 'members'">
              {{ t(`${KEY}.blockedMembers`, { count: view.role.users_count }) }}
            </template>
            <template v-else>{{ t(`${KEY}.text`) }}</template>
          </p>

          <p v-if="error" class="dd__error" role="alert">
            <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>
            {{ error }}
          </p>

          <div class="dd__actions">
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
import RoleEmblem from '@/features/roles/ui/components/RoleEmblem.vue'

const KEY = 'pages.rolesManagement.deleteDialog'

const props = defineProps({
  /** The role view to delete; the dialog is open while this is set. */
  view: { type: Object, default: null },
  busy: { type: Boolean, default: false },
  error: { type: String, default: '' },
})

const emit = defineEmits(['confirm', 'cancel'])

const { t } = useI18n()
const titleId = `dd-${Math.random().toString(36).slice(2, 8)}`
const cancelRef = ref(null)

const blocked = computed(() => Boolean(props.view?.deleteBlock))

function cancel() {
  if (!props.busy) emit('cancel')
}

// Focus starts on the safe choice.
watch(
  () => props.view,
  (view) => {
    if (view) nextTick(() => cancelRef.value?.$el?.focus?.())
  },
)
</script>

<style scoped>
.dd {
  position: fixed;
  inset: 0;
  z-index: 100;
  display: grid;
  place-items: center;
  padding: 20px;
}

.dd__scrim {
  position: absolute;
  inset: 0;
  background: rgba(12, 14, 38, 0.42);
  backdrop-filter: blur(6px);
  -webkit-backdrop-filter: blur(6px);
}

.dd__card {
  position: relative;
  display: grid;
  justify-items: center;
  gap: 12px;
  width: min(440px, 100%);
  padding: 30px 26px 22px;
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  box-shadow: var(--ot-shadow-xl);
  text-align: center;
}

.dd__art {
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

.dd__ring {
  position: absolute;
  inset: 0;
  border-radius: 50%;
  border: 2px solid rgba(251, 113, 133, 0.55);
  animation: ring 2.4s var(--ot-ease-out) infinite;
}

.dd__ring--late {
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

.dd__title {
  margin: 0;
  font-size: var(--ot-t-lg);
  font-weight: 800;
  letter-spacing: -0.02em;
  color: var(--ot-text);
}

.dd__role {
  display: inline-flex;
  align-items: center;
  gap: 9px;
  max-width: 100%;
  padding: 6px 12px 6px 6px;
  padding-inline: 6px 12px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--role) 8%, var(--ot-surface-2));
  border: 1px solid color-mix(in srgb, var(--role) 20%, var(--ot-border));
}

.dd__role-name {
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.dd__role code {
  font-size: 0.7rem;
  font-weight: 700;
  color: var(--ot-text-muted);
}

.dd__text {
  max-width: 350px;
  margin: 0;
  font-size: var(--ot-t-sm);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}

.dd__error {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  padding: 9px 12px;
  border-radius: 10px;
  background: color-mix(in srgb, var(--ot-danger) 9%, var(--ot-surface));
  color: #9f1239;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  text-align: start;
}

.dd__actions {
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

.modal-enter-active .dd__card {
  transition: transform var(--ot-d-slow) var(--ot-ease-spring);
}

.modal-leave-active .dd__card {
  transition: transform var(--ot-d-base) var(--ot-ease);
}

.modal-enter-from,
.modal-leave-to {
  opacity: 0;
}

.modal-enter-from .dd__card,
.modal-leave-to .dd__card {
  transform: translateY(18px) scale(0.95);
}
</style>
