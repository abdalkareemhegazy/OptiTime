<template>
  <Teleport to="body">
    <transition name="modal">
      <div
        v-if="target"
        class="sdd"
        role="alertdialog"
        aria-modal="true"
        :aria-labelledby="titleId"
        @keydown.esc="cancel"
      >
        <div class="sdd__scrim" aria-hidden="true" @click="cancel"></div>

        <div class="sdd__card">
          <span class="sdd__art" :class="{ 'is-move': needsMove }" aria-hidden="true">
            <span class="sdd__ring"></span>
            <span class="sdd__ring sdd__ring--late"></span>
            <i :class="needsMove ? 'bi bi-arrow-left-right' : 'bi bi-trash3'"></i>
          </span>

          <h2 :id="titleId" class="sdd__title">
            {{ needsMove ? t(`${KEY}.moveTitle`) : t(`${KEY}.title`) }}
          </h2>

          <div class="sdd__thing">
            <code dir="ltr">{{ target.code }}</code>
            <span class="sdd__thing-name">{{ target.name }}</span>
          </div>

          <p class="sdd__text">
            {{ needsMove ? t(`${KEY}.moveText`, { count: staff.instructors }) : t(`${KEY}.text`) }}
          </p>

          <dl v-if="needsMove" class="sdd__impact">
            <div class="sdd__impact-cell">
              <dt>
                <i class="bi bi-people" aria-hidden="true"></i>
                {{ t(`${KEY}.staff`) }}
              </dt>
              <dd>{{ staff.instructors }}</dd>
            </div>
            <div class="sdd__impact-cell">
              <dt>
                <i class="bi bi-diagram-3" aria-hidden="true"></i>
                {{ t(`${KEY}.sections`) }}
              </dt>
              <dd>{{ staff.sections }}</dd>
            </div>
            <div class="sdd__impact-cell">
              <dt>
                <i class="bi bi-calendar2-week" aria-hidden="true"></i>
                {{ t(`${KEY}.lectures`) }}
              </dt>
              <dd>{{ staff.lectures }}</dd>
            </div>
          </dl>

          <div v-if="needsMove && targets.length" class="sdd__pick">
            <label class="sdd__label" :for="selectId">{{ t(`${KEY}.moveLabel`) }}</label>
            <div class="select">
              <i class="bi bi-signpost-split select__icon" aria-hidden="true"></i>
              <select :id="selectId" v-model="moveTo" class="select__field" :disabled="busy">
                <option value="">{{ t(`${KEY}.movePlaceholder`) }}</option>
                <option v-for="option in targets" :key="option.id" :value="option.id">
                  {{ option.name }} ({{ option.code }})
                </option>
              </select>
              <i class="bi bi-chevron-down select__chev" aria-hidden="true"></i>
            </div>
            <p class="sdd__hint">{{ t(`${KEY}.moveHint`) }}</p>
          </div>

          <p v-else-if="needsMove" class="sdd__advice">
            <i class="bi bi-lightbulb" aria-hidden="true"></i>
            {{ t(`${KEY}.noTargets`) }}
          </p>

          <p v-if="error" class="sdd__error" role="alert">
            <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>
            {{ error }}
          </p>

          <div class="sdd__actions">
            <AppActionButton :disabled="busy" variant="quiet" @click="cancel">
              {{ t(`${KEY}.cancel`) }}
            </AppActionButton>
            <AppActionButton
              v-if="!needsMove || targets.length"
              :disabled="needsMove && !moveTo"
              :icon="needsMove ? 'bi bi-arrow-left-right' : 'bi bi-trash3'"
              :loading="busy"
              variant="danger"
              @click="$emit('confirm', moveTo)"
            >
              {{ confirmLabel }}
            </AppActionButton>
          </div>
        </div>
      </div>
    </transition>
  </Teleport>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppActionButton from '@/components/common/AppActionButton.vue'

const KEY = 'pages.specialitiesManagement.deleteDialog'

const props = defineProps({
  /** The decorated speciality to delete; open while it is set. */
  target: { type: Object, default: null },
  /** Switched-on specialities its staff could move to. */
  targets: { type: Array, default: () => [] },
  /** What the server reported when it refused, which may be newer than the card. */
  refusal: { type: Object, default: null },
  busy: { type: Boolean, default: false },
  error: { type: String, default: '' },
})

const emit = defineEmits(['confirm', 'cancel'])

const { t } = useI18n()
const uid = `sdd-${Math.random().toString(36).slice(2, 8)}`
const titleId = `${uid}-title`
const selectId = `${uid}-move`
const moveTo = ref('')

watch(
  () => props.target?.id,
  () => {
    moveTo.value = ''
  },
)

const staff = computed(() => ({
  instructors: props.refusal?.instructors ?? props.target?.instructors ?? 0,
  sections: props.refusal?.sections ?? props.target?.sections ?? 0,
  lectures: props.refusal?.lectures ?? props.target?.lectures ?? 0,
}))

/** With staff on it, deleting is really a move: nobody may be deleted along with it. */
const needsMove = computed(() => Boolean(props.target) && staff.value.instructors > 0)

const confirmLabel = computed(() => {
  if (props.busy) return t(`${KEY}.working`)
  return needsMove.value
    ? t(`${KEY}.moveConfirm`, { count: staff.value.instructors })
    : t(`${KEY}.confirm`)
})

function cancel() {
  if (!props.busy) emit('cancel')
}
</script>

<style scoped>
.sdd {
  position: fixed;
  inset: 0;
  z-index: 1300;
  display: grid;
  place-items: center;
  padding: 20px;
}

.sdd__scrim {
  position: absolute;
  inset: 0;
  background: color-mix(in srgb, #0f172a 48%, transparent);
  backdrop-filter: blur(3px);
}

.sdd__card {
  position: relative;
  width: min(460px, 100%);
  max-height: calc(100vh - 40px);
  overflow-y: auto;
  padding: 26px 24px 20px;
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-xl);
  text-align: center;
}

.sdd__art {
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

.sdd__art.is-move {
  background: color-mix(in srgb, #7c3aed 13%, transparent);
  color: #6d28d9;
}

.sdd__ring {
  position: absolute;
  inset: 0;
  border-radius: 50%;
  border: 2px solid currentColor;
  opacity: 0;
  animation: ripple 2.6s var(--ot-ease-out) infinite;
}

.sdd__ring--late {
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

.sdd__title {
  margin: 0 0 10px;
  font-size: var(--ot-t-md);
  font-weight: 900;
  color: var(--ot-text);
  overflow-wrap: anywhere;
}

.sdd__thing {
  display: flex;
  align-items: center;
  justify-content: center;
  flex-wrap: wrap;
  gap: 8px;
  margin-bottom: 10px;
}

.sdd__thing code {
  padding: 2px 8px;
  border-radius: 6px;
  background: color-mix(in srgb, #7c3aed 12%, transparent);
  color: #5b21b6;
  font-size: 0.72rem;
  font-weight: 800;
}

.sdd__thing-name {
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
}

.sdd__text {
  margin: 0 0 14px;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
  line-height: 1.6;
}

.sdd__impact {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 8px;
  margin: 0 0 14px;
  padding: 12px;
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface-2);
}

.sdd__impact-cell dt {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 5px;
  font-size: 0.62rem;
  font-weight: 700;
  color: var(--ot-text-faint);
}

.sdd__impact-cell dt i {
  font-size: 10px;
}

.sdd__impact-cell dd {
  margin: 3px 0 0;
  font-size: var(--ot-t-md);
  font-weight: 900;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.sdd__pick {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 6px;
  margin-bottom: 14px;
  text-align: start;
}

.sdd__label {
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text);
}

.select {
  position: relative;
  display: flex;
  align-items: center;
  height: 40px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-fast) var(--ot-ease);
}

.select:focus-within {
  border-color: #7c3aed;
  box-shadow: 0 0 0 3px color-mix(in srgb, #7c3aed 17%, transparent);
}

.select__icon {
  position: absolute;
  inset-inline-start: 12px;
  color: var(--ot-text-faint);
  font-size: 13px;
  pointer-events: none;
}

.select__field {
  width: 100%;
  height: 100%;
  min-width: 0;
  padding-inline: 34px;
  border: none;
  border-radius: inherit;
  background: none;
  font: inherit;
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
  appearance: none;
  cursor: pointer;
}

.select__field:focus {
  outline: none;
}

.select__chev {
  position: absolute;
  inset-inline-end: 12px;
  color: var(--ot-text-faint);
  font-size: 11px;
  pointer-events: none;
}

.sdd__hint {
  margin: 0;
  font-size: 0.66rem;
  color: var(--ot-text-faint);
  line-height: 1.5;
}

.sdd__advice {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  margin: 0 0 12px;
  padding: 9px 12px;
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, #7c3aed 10%, transparent);
  color: #5b21b6;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  text-align: start;
  line-height: 1.5;
}

.sdd__advice i {
  margin-top: 2px;
  font-size: 12px;
}

.sdd__error {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 7px;
  margin: 0 0 12px;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: #be123c;
}

.sdd__actions {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
}

.modal-enter-active .sdd__card,
.modal-leave-active .sdd__card {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.modal-enter-active .sdd__scrim,
.modal-leave-active .sdd__scrim {
  transition: opacity var(--ot-d-base) var(--ot-ease);
}

.modal-enter-from .sdd__card,
.modal-leave-to .sdd__card {
  opacity: 0;
  transform: scale(0.94) translateY(10px);
}

.modal-enter-from .sdd__scrim,
.modal-leave-to .sdd__scrim {
  opacity: 0;
}

@media (prefers-reduced-motion: reduce) {
  .sdd__ring {
    animation: none;
  }
}
</style>
