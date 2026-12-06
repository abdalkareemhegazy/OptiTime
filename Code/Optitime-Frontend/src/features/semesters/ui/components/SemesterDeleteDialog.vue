<template>
  <Teleport to="body">
    <transition name="modal">
      <div
        v-if="target"
        class="mdd"
        role="alertdialog"
        aria-modal="true"
        :aria-labelledby="titleId"
        @keydown.esc="cancel"
      >
        <div class="mdd__scrim" aria-hidden="true" @click="cancel"></div>

        <div class="mdd__card">
          <span class="mdd__art" :class="{ 'is-blocked': blocked }" aria-hidden="true">
            <span class="mdd__ring"></span>
            <span class="mdd__ring mdd__ring--late"></span>
            <i :class="blocked ? 'bi bi-shield-lock' : 'bi bi-trash3'"></i>
          </span>

          <h2 :id="titleId" class="mdd__title">
            {{ blocked ? t(`${KEY}.blockedTitle`) : t(`${KEY}.title`) }}
          </h2>

          <div class="mdd__thing">
            <code dir="ltr">{{ target.code }}</code>
            <span class="mdd__thing-name">{{ target.name }}</span>
          </div>

          <p class="mdd__text">
            {{
              isCurrent
                ? t(`${KEY}.currentText`)
                : blocked
                  ? t(`${KEY}.blockedText`)
                  : t(`${KEY}.text`)
            }}
          </p>

          <dl v-if="blocked && !isCurrent" class="mdd__impact">
            <div class="mdd__impact-cell">
              <dt>
                <i class="bi bi-journals" aria-hidden="true"></i>
                {{ t(`${KEY}.offerings`) }}
              </dt>
              <dd>{{ facts.offerings }}</dd>
            </div>
            <div class="mdd__impact-cell">
              <dt>
                <i class="bi bi-calendar3-week" aria-hidden="true"></i>
                {{ t(`${KEY}.plans`) }}
              </dt>
              <dd>{{ facts.plans }}</dd>
            </div>
            <div class="mdd__impact-cell">
              <dt>
                <i class="bi bi-grid-3x3-gap" aria-hidden="true"></i>
                {{ t(`${KEY}.lectures`) }}
              </dt>
              <dd>{{ facts.lectures }}</dd>
            </div>
          </dl>

          <p v-if="blocked" class="mdd__advice">
            <i class="bi bi-lightbulb" aria-hidden="true"></i>
            {{ isCurrent ? t(`${KEY}.currentAdvice`) : t(`${KEY}.blockedAdvice`) }}
          </p>

          <p v-if="error" class="mdd__error" role="alert">
            <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>
            {{ error }}
          </p>

          <div class="mdd__actions">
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

const KEY = 'pages.semestersManagement.deleteDialog'

const props = defineProps({
  /** The decorated semester to delete; open while it is set. */
  target: { type: Object, default: null },
  /** What the server reported when it refused, which may be newer than the card. */
  refusal: { type: Object, default: null },
  busy: { type: Boolean, default: false },
  error: { type: String, default: '' },
})

const emit = defineEmits(['confirm', 'cancel'])

const { t } = useI18n()
const titleId = `mdd-${Math.random().toString(36).slice(2, 8)}`

const facts = computed(() => ({
  offerings: props.refusal?.offerings ?? props.target?.offerings ?? 0,
  plans: props.refusal?.plans ?? props.target?.plans ?? 0,
  lectures: props.refusal?.lectures ?? props.target?.lectures ?? 0,
  graded: props.refusal?.graded ?? props.target?.graded ?? 0,
}))

/** The current term is never deleted, whatever else it holds. */
const isCurrent = computed(
  () => Boolean(props.refusal?.isCurrent) || Boolean(props.target?.isCurrent),
)

const blocked = computed(
  () =>
    Boolean(props.target) &&
    (isCurrent.value ||
      facts.value.offerings > 0 ||
      facts.value.plans > 0 ||
      facts.value.lectures > 0),
)

function cancel() {
  if (!props.busy) emit('cancel')
}
</script>

<style scoped>
.mdd {
  position: fixed;
  inset: 0;
  z-index: 1300;
  display: grid;
  place-items: center;
  padding: 20px;
}

.mdd__scrim {
  position: absolute;
  inset: 0;
  background: color-mix(in srgb, #0f172a 48%, transparent);
  backdrop-filter: blur(3px);
}

.mdd__card {
  position: relative;
  width: min(440px, 100%);
  max-height: calc(100vh - 40px);
  overflow-y: auto;
  padding: 26px 24px 20px;
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-xl);
  text-align: center;
}

.mdd__art {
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

.mdd__art.is-blocked {
  background: color-mix(in srgb, #0d9488 13%, transparent);
  color: #0f766e;
}

.mdd__ring {
  position: absolute;
  inset: 0;
  border-radius: 50%;
  border: 2px solid currentColor;
  opacity: 0;
  animation: ripple 2.6s var(--ot-ease-out) infinite;
}

.mdd__ring--late {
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

.mdd__title {
  margin: 0 0 10px;
  font-size: var(--ot-t-md);
  font-weight: 900;
  color: var(--ot-text);
  overflow-wrap: anywhere;
}

.mdd__thing {
  display: flex;
  align-items: center;
  justify-content: center;
  flex-wrap: wrap;
  gap: 8px;
  margin-bottom: 10px;
}

.mdd__thing code {
  padding: 2px 8px;
  border-radius: 6px;
  background: color-mix(in srgb, #0d9488 12%, transparent);
  color: #115e59;
  font-size: 0.72rem;
  font-weight: 800;
}

.mdd__thing-name {
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
}

.mdd__text {
  margin: 0 0 14px;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
  line-height: 1.6;
}

.mdd__impact {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 8px;
  margin: 0 0 12px;
  padding: 12px;
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface-2);
}

.mdd__impact-cell dt {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 5px;
  font-size: 0.62rem;
  font-weight: 700;
  color: var(--ot-text-faint);
}

.mdd__impact-cell dt i {
  font-size: 10px;
}

.mdd__impact-cell dd {
  margin: 3px 0 0;
  font-size: var(--ot-t-md);
  font-weight: 900;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.mdd__advice {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  margin: 0 0 12px;
  padding: 9px 12px;
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, #0d9488 10%, transparent);
  color: #115e59;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  text-align: start;
  line-height: 1.5;
}

.mdd__advice i {
  margin-top: 2px;
  font-size: 12px;
}

.mdd__error {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 7px;
  margin: 0 0 12px;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: #be123c;
}

.mdd__actions {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
}

.modal-enter-active .mdd__card,
.modal-leave-active .mdd__card {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.modal-enter-active .mdd__scrim,
.modal-leave-active .mdd__scrim {
  transition: opacity var(--ot-d-base) var(--ot-ease);
}

.modal-enter-from .mdd__card,
.modal-leave-to .mdd__card {
  opacity: 0;
  transform: scale(0.94) translateY(10px);
}

.modal-enter-from .mdd__scrim,
.modal-leave-to .mdd__scrim {
  opacity: 0;
}

@media (prefers-reduced-motion: reduce) {
  .mdd__ring {
    animation: none;
  }
}
</style>
