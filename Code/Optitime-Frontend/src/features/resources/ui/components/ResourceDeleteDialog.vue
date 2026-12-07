<template>
  <Teleport to="body">
    <transition name="modal">
      <div
        v-if="target"
        class="rd"
        role="alertdialog"
        aria-modal="true"
        :aria-labelledby="titleId"
        @keydown.esc="cancel"
      >
        <div class="rd__scrim" aria-hidden="true" @click="cancel"></div>

        <div class="rd__card">
          <span class="rd__art" :class="{ 'is-blocked': blocked }" aria-hidden="true">
            <span class="rd__ring"></span>
            <span class="rd__ring rd__ring--late"></span>
            <i :class="blocked ? 'bi bi-door-open-fill' : 'bi bi-trash3-fill'"></i>
          </span>

          <h2 :id="titleId" class="rd__title">
            {{ blocked ? t(`${KEY}.blockedTitle`) : t(`${KEY}.title`, { name: target.name }) }}
          </h2>

          <div class="rd__thing">
            <span class="rd__thing-icon"><i :class="target.typeIcon" aria-hidden="true"></i></span>
            <span class="rd__thing-name">{{ target.name }}</span>
            <code>{{ target.type }}</code>
          </div>

          <p class="rd__text">{{ blocked ? t(`${KEY}.blockedText`) : t(`${KEY}.text`) }}</p>

          <dl v-if="blocked" class="rd__impact">
            <div class="rd__impact-cell">
              <dt>
                <i class="bi bi-door-closed" aria-hidden="true"></i>
                {{ t(`${KEY}.rooms`) }}
              </dt>
              <dd>{{ rooms || target.roomsCount }}</dd>
            </div>
            <div class="rd__impact-cell">
              <dt>
                <i class="bi bi-boxes" aria-hidden="true"></i>
                {{ t(`${KEY}.units`) }}
              </dt>
              <dd>{{ target.quantity }}</dd>
            </div>
          </dl>

          <ul v-if="blocked && target.rooms.length" class="rd__rooms">
            <li v-for="room in target.rooms.slice(0, 6)" :key="room.id">{{ room.name }}</li>
            <li v-if="target.rooms.length > 6" class="rd__rooms-more">
              {{ t(`${KEY}.moreRooms`, { count: target.rooms.length - 6 }) }}
            </li>
          </ul>

          <p v-if="blocked" class="rd__advice">
            <i class="bi bi-lightbulb" aria-hidden="true"></i>
            {{ t(`${KEY}.advice`) }}
          </p>

          <p v-if="error" class="rd__error" role="alert">
            <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>
            {{ error }}
          </p>

          <div class="rd__actions">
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

const KEY = 'pages.resourcesManagement.deleteDialog'

const props = defineProps({
  /** The decorated resource to delete; open while it is set. */
  target: { type: Object, default: null },
  /** Rooms the server reported, when it refused. */
  rooms: { type: Number, default: 0 },
  busy: { type: Boolean, default: false },
  error: { type: String, default: '' },
})

const emit = defineEmits(['confirm', 'cancel'])

const { t } = useI18n()
const titleId = `rd-${Math.random().toString(36).slice(2, 8)}`

/** Equipment installed in rooms stays; removing it would strip those rooms. */
const blocked = computed(
  () => Boolean(props.target) && (props.target.roomsCount > 0 || props.rooms > 0),
)

function cancel() {
  if (!props.busy) emit('cancel')
}
</script>

<style scoped>
.rd {
  position: fixed;
  inset: 0;
  z-index: 1300;
  display: grid;
  place-items: center;
  padding: 20px;
}

.rd__scrim {
  position: absolute;
  inset: 0;
  background: color-mix(in srgb, #0f172a 48%, transparent);
  backdrop-filter: blur(3px);
}

.rd__card {
  position: relative;
  width: min(430px, 100%);
  padding: 26px 24px 20px;
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-xl);
  text-align: center;
}

.rd__art {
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

.rd__art.is-blocked {
  background: color-mix(in srgb, #7c3aed 14%, transparent);
  color: #6d28d9;
}

.rd__ring {
  position: absolute;
  inset: 0;
  border-radius: 50%;
  border: 2px solid currentColor;
  opacity: 0;
  animation: ripple 2.6s var(--ot-ease-out) infinite;
}

.rd__ring--late {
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

.rd__title {
  margin: 0 0 10px;
  font-size: var(--ot-t-md);
  font-weight: 900;
  color: var(--ot-text);
  overflow-wrap: anywhere;
}

.rd__thing {
  display: flex;
  align-items: center;
  justify-content: center;
  flex-wrap: wrap;
  gap: 8px;
  margin-bottom: 10px;
}

.rd__thing-icon {
  display: grid;
  place-items: center;
  width: 26px;
  height: 26px;
  border-radius: 7px;
  background: color-mix(in srgb, #7c3aed 12%, transparent);
  color: #6d28d9;
  font-size: 12px;
}

.rd__thing-name {
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
}

.rd__thing code {
  padding: 2px 7px;
  border-radius: 6px;
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
  font-size: 0.68rem;
}

.rd__text {
  margin: 0 0 14px;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
  line-height: 1.6;
}

.rd__impact {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 8px;
  margin: 0 0 12px;
  padding: 12px;
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface-2);
}

.rd__impact-cell dt {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 5px;
  font-size: 0.62rem;
  font-weight: 700;
  color: var(--ot-text-faint);
}

.rd__impact-cell dt i {
  font-size: 10px;
}

.rd__impact-cell dd {
  margin: 3px 0 0;
  font-size: var(--ot-t-md);
  font-weight: 900;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.rd__rooms {
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  gap: 5px;
  margin: 0 0 12px;
  padding: 0;
  list-style: none;
}

.rd__rooms li {
  padding: 2px 9px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
  font-size: 0.64rem;
  font-weight: 700;
}

.rd__rooms-more {
  background: transparent !important;
  color: var(--ot-text-faint) !important;
}

.rd__advice {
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

.rd__advice i {
  margin-top: 2px;
  font-size: 12px;
}

.rd__error {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 7px;
  margin: 0 0 12px;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: #be123c;
}

.rd__actions {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
}

.modal-enter-active .rd__card,
.modal-leave-active .rd__card {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.modal-enter-active .rd__scrim,
.modal-leave-active .rd__scrim {
  transition: opacity var(--ot-d-base) var(--ot-ease);
}

.modal-enter-from .rd__card,
.modal-leave-to .rd__card {
  opacity: 0;
  transform: scale(0.94) translateY(10px);
}

.modal-enter-from .rd__scrim,
.modal-leave-to .rd__scrim {
  opacity: 0;
}

@media (prefers-reduced-motion: reduce) {
  .rd__ring {
    animation: none;
  }
}
</style>
