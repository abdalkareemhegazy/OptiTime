<template>
  <Teleport to="body">
    <transition name="modal">
      <div
        v-if="target"
        class="od"
        role="alertdialog"
        aria-modal="true"
        :aria-labelledby="titleId"
        @keydown.esc="cancel"
      >
        <div class="od__scrim" aria-hidden="true" @click="cancel"></div>

        <div class="od__card" :style="{ '--tone': target.color || tone }">
          <span class="od__art" :class="{ 'is-blocked': blocked }" aria-hidden="true">
            <span class="od__ring"></span>
            <span class="od__ring od__ring--late"></span>
            <i :class="blocked ? 'bi bi-shield-exclamation' : 'bi bi-trash3-fill'"></i>
          </span>

          <h2 :id="titleId" class="od__title">
            {{
              blocked
                ? t(`${KEY}.blockedTitle`)
                : t(`${KEY}.title.${target.kind}`, { name: target.name })
            }}
          </h2>

          <div class="od__entity">
            <OrgEmblem
              :color="target.color || tone"
              :fallback-icon="target.kind === 'faculty' ? 'bi bi-bank' : 'bi bi-diagram-2'"
              :icon="target.icon"
              :initials="target.initials"
              size="sm"
            />
            <span class="od__entity-name">{{ target.name }}</span>
            <code dir="ltr">{{ target.code }}</code>
          </div>

          <p class="od__text">
            {{ blocked ? t(`${KEY}.blockedText.${target.kind}`) : t(`${KEY}.text.${target.kind}`) }}
          </p>

          <!-- Exactly what sits inside it right now. -->
          <dl v-if="impact.length" class="od__impact" :class="{ 'is-blocked': blocked }">
            <div v-for="item in impact" :key="item.key" class="od__impact-cell">
              <dt>
                <i :class="item.icon" aria-hidden="true"></i>
                {{ item.label }}
              </dt>
              <dd>{{ item.value }}</dd>
            </div>
          </dl>

          <p v-if="blocked" class="od__advice">
            <i class="bi bi-info-circle" aria-hidden="true"></i>
            {{ t(`${KEY}.advice`) }}
          </p>

          <p v-if="error" class="od__error" role="alert">
            <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>
            {{ error }}
          </p>

          <div class="od__actions">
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
import { DEFAULT_FACULTY_COLOR } from '@/features/organization/lib/orgStructure'
import OrgEmblem from '@/features/organization/ui/components/OrgEmblem.vue'

const KEY = 'pages.organization.deleteDialog'
const PAGE = 'pages.organization'

const props = defineProps({
  /** The decorated faculty or department to delete; open while it is set. */
  target: { type: Object, default: null },
  busy: { type: Boolean, default: false },
  error: { type: String, default: '' },
})

const emit = defineEmits(['confirm', 'cancel'])

const { t } = useI18n()
const tone = DEFAULT_FACULTY_COLOR
const titleId = `od-${Math.random().toString(36).slice(2, 8)}`
const cancelRef = ref(null)

/** Courses and people are never destroyed silently: they must be moved first. */
const blocked = computed(
  () => Boolean(props.target) && (props.target.courses > 0 || props.target.members > 0),
)

const impact = computed(() => {
  const target = props.target
  if (!target) return []
  const cells = []
  if (target.kind === 'faculty') {
    cells.push({
      key: 'departments',
      icon: 'bi bi-diagram-3',
      label: t(`${PAGE}.metrics.departments`),
      value: target.departments?.length ?? 0,
    })
  }
  cells.push(
    {
      key: 'courses',
      icon: 'bi bi-journal-bookmark',
      label: t(`${PAGE}.metrics.courses`),
      value: target.courses,
    },
    {
      key: 'members',
      icon: 'bi bi-people',
      label: t(`${PAGE}.metrics.members`),
      value: target.members,
    },
  )
  return cells
})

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
.od {
  position: fixed;
  inset: 0;
  z-index: 100;
  display: grid;
  place-items: center;
  padding: 20px;
}

.od__scrim {
  position: absolute;
  inset: 0;
  background: rgba(12, 14, 38, 0.42);
  backdrop-filter: blur(6px);
  -webkit-backdrop-filter: blur(6px);
}

.od__card {
  position: relative;
  display: grid;
  justify-items: center;
  gap: 12px;
  width: min(460px, 100%);
  padding: 30px 26px 22px;
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  box-shadow: var(--ot-shadow-xl);
  text-align: center;
}

.od__art {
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

.od__art.is-blocked {
  background: linear-gradient(140deg, #fbbf24, #d97706);
  box-shadow: 0 16px 32px -12px rgba(217, 119, 6, 0.5);
}

.od__ring {
  position: absolute;
  inset: 0;
  border-radius: 50%;
  border: 2px solid rgba(251, 113, 133, 0.5);
  animation: ring 2.4s var(--ot-ease-out) infinite;
}

.od__art.is-blocked .od__ring {
  border-color: rgba(251, 191, 36, 0.55);
}

.od__ring--late {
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

.od__title {
  margin: 0;
  font-size: var(--ot-t-lg);
  font-weight: 800;
  letter-spacing: -0.02em;
  line-height: var(--ot-lh-snug);
  color: var(--ot-text);
}

.od__entity {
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

.od__entity-name {
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.od__entity code {
  font-size: 0.7rem;
  font-weight: 700;
  color: var(--ot-text-muted);
}

.od__text {
  max-width: 370px;
  margin: 0;
  font-size: var(--ot-t-sm);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}

.od__impact {
  display: grid;
  grid-auto-flow: column;
  grid-auto-columns: minmax(0, 1fr);
  width: 100%;
  margin: 4px 0 0;
  border-radius: var(--ot-r-md);
  border: 1px solid var(--ot-border);
  overflow: hidden;
}

.od__impact.is-blocked {
  border-color: color-mix(in srgb, var(--ot-amber) 45%, var(--ot-border));
  background: color-mix(in srgb, var(--ot-amber) 7%, transparent);
}

.od__impact-cell {
  display: grid;
  gap: 3px;
  padding: 11px 8px;
  border-inline-start: 1px solid var(--ot-border-soft);
}

.od__impact-cell:first-child {
  border-inline-start: none;
}

.od__impact dt {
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

.od__impact dd {
  margin: 0;
  font-size: 1.2rem;
  font-weight: 800;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.od__advice,
.od__error {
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

.od__advice {
  background: var(--ot-surface-2);
  color: var(--ot-text-muted);
}

.od__error {
  background: color-mix(in srgb, var(--ot-danger) 9%, var(--ot-surface));
  color: #9f1239;
}

.od__actions {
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

.modal-enter-active .od__card {
  transition: transform var(--ot-d-slow) var(--ot-ease-spring);
}

.modal-leave-active .od__card {
  transition: transform var(--ot-d-base) var(--ot-ease);
}

.modal-enter-from,
.modal-leave-to {
  opacity: 0;
}

.modal-enter-from .od__card,
.modal-leave-to .od__card {
  transform: translateY(18px) scale(0.95);
}
</style>
