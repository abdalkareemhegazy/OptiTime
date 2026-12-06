<template>
  <Teleport to="body">
    <transition name="modal">
      <div
        v-if="target"
        class="cdd"
        role="alertdialog"
        aria-modal="true"
        :aria-labelledby="titleId"
        @keydown.esc="cancel"
      >
        <div class="cdd__scrim" aria-hidden="true" @click="cancel"></div>

        <div class="cdd__card">
          <span class="cdd__art" :class="{ 'is-blocked': blocked }" aria-hidden="true">
            <span class="cdd__ring"></span>
            <span class="cdd__ring cdd__ring--late"></span>
            <i :class="blocked ? 'bi bi-journal-check' : 'bi bi-journal-x'"></i>
          </span>

          <h2 :id="titleId" class="cdd__title">
            {{ blocked ? t(`${KEY}.blockedTitle`) : t(`${KEY}.title`, { name: target.name }) }}
          </h2>

          <div class="cdd__thing">
            <code dir="ltr">{{ target.code }}</code>
            <span class="cdd__thing-name">{{ target.name }}</span>
          </div>

          <p class="cdd__text">{{ blocked ? t(`${KEY}.blockedText`) : t(`${KEY}.text`) }}</p>

          <dl v-if="blocked" class="cdd__impact">
            <div class="cdd__impact-cell">
              <dt>
                <i class="bi bi-calendar2-check" aria-hidden="true"></i>
                {{ t(`${KEY}.published`) }}
              </dt>
              <dd>{{ facts.published }}</dd>
            </div>
            <div class="cdd__impact-cell">
              <dt>
                <i class="bi bi-journal-check" aria-hidden="true"></i>
                {{ t(`${KEY}.graded`) }}
              </dt>
              <dd>{{ facts.graded }}</dd>
            </div>
            <div class="cdd__impact-cell">
              <dt>
                <i class="bi bi-diagram-2" aria-hidden="true"></i>
                {{ t(`${KEY}.requiredBy`) }}
              </dt>
              <dd>{{ facts.requiredBy }}</dd>
            </div>
          </dl>

          <p v-else-if="target.sessions" class="cdd__note">
            <i class="bi bi-info-circle" aria-hidden="true"></i>
            {{ t(`${KEY}.draftNote`, { count: target.sessions }) }}
          </p>

          <p v-if="blocked" class="cdd__advice">
            <i class="bi bi-lightbulb" aria-hidden="true"></i>
            {{ t(`${KEY}.advice`) }}
          </p>

          <p v-if="error" class="cdd__error" role="alert">
            <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>
            {{ error }}
          </p>

          <div class="cdd__actions">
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

const KEY = 'pages.coursesManagement.deleteDialog'

const props = defineProps({
  /** The decorated course to delete; open while it is set. */
  target: { type: Object, default: null },
  /** What the server reported when it refused, which may be newer than the card. */
  refusal: { type: Object, default: null },
  busy: { type: Boolean, default: false },
  error: { type: String, default: '' },
})

const emit = defineEmits(['confirm', 'cancel'])

const { t } = useI18n()
const titleId = `cdd-${Math.random().toString(36).slice(2, 8)}`

const facts = computed(() => ({
  published: props.refusal?.published ?? props.target?.published ?? 0,
  graded: props.refusal?.graded ?? props.target?.graded ?? 0,
  requiredBy: props.refusal?.requiredBy ?? props.target?.requiredBy ?? 0,
}))

/** Published lectures, marks, or other courses depending on it keep it in place. */
const blocked = computed(
  () =>
    Boolean(props.target) &&
    (facts.value.published > 0 || facts.value.graded > 0 || facts.value.requiredBy > 0),
)

function cancel() {
  if (!props.busy) emit('cancel')
}
</script>

<style scoped>
.cdd {
  position: fixed;
  inset: 0;
  z-index: 1300;
  display: grid;
  place-items: center;
  padding: 20px;
}

.cdd__scrim {
  position: absolute;
  inset: 0;
  background: color-mix(in srgb, #0f172a 48%, transparent);
  backdrop-filter: blur(3px);
}

.cdd__card {
  position: relative;
  width: min(440px, 100%);
  padding: 26px 24px 20px;
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-xl);
  text-align: center;
}

.cdd__art {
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

.cdd__art.is-blocked {
  background: color-mix(in srgb, #0284c7 13%, transparent);
  color: #0369a1;
}

.cdd__ring {
  position: absolute;
  inset: 0;
  border-radius: 50%;
  border: 2px solid currentColor;
  opacity: 0;
  animation: ripple 2.6s var(--ot-ease-out) infinite;
}

.cdd__ring--late {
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

.cdd__title {
  margin: 0 0 10px;
  font-size: var(--ot-t-md);
  font-weight: 900;
  color: var(--ot-text);
  overflow-wrap: anywhere;
}

.cdd__thing {
  display: flex;
  align-items: center;
  justify-content: center;
  flex-wrap: wrap;
  gap: 8px;
  margin-bottom: 10px;
}

.cdd__thing code {
  padding: 2px 8px;
  border-radius: 6px;
  background: color-mix(in srgb, #0284c7 12%, transparent);
  color: #075985;
  font-size: 0.72rem;
  font-weight: 800;
}

.cdd__thing-name {
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
}

.cdd__text {
  margin: 0 0 14px;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
  line-height: 1.6;
}

.cdd__impact {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 8px;
  margin: 0 0 12px;
  padding: 12px;
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface-2);
}

.cdd__impact-cell dt {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 5px;
  font-size: 0.62rem;
  font-weight: 700;
  color: var(--ot-text-faint);
}

.cdd__impact-cell dt i {
  font-size: 10px;
}

.cdd__impact-cell dd {
  margin: 3px 0 0;
  font-size: var(--ot-t-md);
  font-weight: 900;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.cdd__note,
.cdd__advice {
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

.cdd__note {
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
}

.cdd__advice {
  background: color-mix(in srgb, #0284c7 10%, transparent);
  color: #075985;
}

.cdd__note i,
.cdd__advice i {
  margin-top: 2px;
  font-size: 12px;
}

.cdd__error {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 7px;
  margin: 0 0 12px;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: #be123c;
}

.cdd__actions {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
}

.modal-enter-active .cdd__card,
.modal-leave-active .cdd__card {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.modal-enter-active .cdd__scrim,
.modal-leave-active .cdd__scrim {
  transition: opacity var(--ot-d-base) var(--ot-ease);
}

.modal-enter-from .cdd__card,
.modal-leave-to .cdd__card {
  opacity: 0;
  transform: scale(0.94) translateY(10px);
}

.modal-enter-from .cdd__scrim,
.modal-leave-to .cdd__scrim {
  opacity: 0;
}

@media (prefers-reduced-motion: reduce) {
  .cdd__ring {
    animation: none;
  }
}
</style>
