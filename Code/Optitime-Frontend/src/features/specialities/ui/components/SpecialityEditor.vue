<template>
  <Teleport to="body">
    <transition name="drawer" @after-enter="focusFirst" @after-leave="restoreFocus">
      <div
        v-if="editor.open"
        class="se"
        @keydown.esc.stop="editor.requestClose()"
        @keydown.tab="trapTab"
      >
        <div class="se__scrim" aria-hidden="true" @click="editor.requestClose()"></div>

        <aside
          ref="panelEl"
          class="se__panel"
          role="dialog"
          aria-modal="true"
          :aria-labelledby="titleId"
          tabindex="-1"
        >
          <header class="se__head">
            <span class="se__cover" aria-hidden="true">
              <span class="se__orb"></span>
              <span class="se__mesh"></span>
            </span>

            <div class="se__head-row">
              <span class="se__badge" aria-hidden="true">{{ initials }}</span>
              <div class="se__titles">
                <p class="se__eyebrow">{{ t(`${KEY}.titles.${editor.mode}`) }}</p>
                <h2 :id="titleId" class="se__title">{{ previewName }}</h2>
                <div class="se__chips">
                  <span class="se__chip">
                    <i class="bi bi-people" aria-hidden="true"></i>
                    {{ t(`${KEY}.chips.staff`, { count: editor.staff.instructors }) }}
                  </span>
                  <span v-if="editor.staff.sections" class="se__chip">
                    <i class="bi bi-diagram-3" aria-hidden="true"></i>
                    {{ t(`${KEY}.chips.sections`, { count: editor.staff.sections }) }}
                  </span>
                  <span v-if="editor.readOnly" class="se__chip se__chip--view">
                    <i class="bi bi-eye" aria-hidden="true"></i>
                    {{ t(`${KEY}.viewOnly`) }}
                  </span>
                </div>
              </div>
              <button
                type="button"
                class="se__close"
                :aria-label="t(`${KEY}.close`)"
                @click="editor.requestClose()"
              >
                <i class="bi bi-x-lg" aria-hidden="true"></i>
              </button>
            </div>
          </header>

          <div class="se__body">
            <section class="se__section se__section--first">
              <div class="se__sec-head">
                <h3 class="se__sec-title">{{ t(`${KEY}.sections.identity`) }}</h3>
                <p class="se__sec-hint">{{ t(`${KEY}.sections.identityHint`) }}</p>
              </div>

              <div class="field">
                <label class="field__label" :for="`${uid}-code`">{{
                  t(`${KEY}.fields.code`)
                }}</label>
                <SettingsInput
                  :disabled="editor.readOnly"
                  icon="bi bi-upc-scan"
                  :input-id="`${uid}-code`"
                  :invalid="Boolean(editor.errors.code)"
                  :model-value="editor.draft.code"
                  :placeholder="t(`${KEY}.fields.codePlaceholder`)"
                  @update:model-value="editor.setField('code', $event)"
                />
                <p v-if="editor.errors.code" class="field__error">{{ editor.errors.code }}</p>
                <p v-else class="field__hint">{{ t(`${KEY}.fields.codeHint`) }}</p>
              </div>

              <div class="se__grid">
                <div class="field">
                  <label class="field__label" :for="`${uid}-name-ar`">{{
                    t(`${KEY}.fields.nameAr`)
                  }}</label>
                  <SettingsInput
                    :disabled="editor.readOnly"
                    icon="bi bi-translate"
                    :input-id="`${uid}-name-ar`"
                    :invalid="Boolean(editor.errors.name_ar)"
                    :model-value="editor.draft.name_ar"
                    :placeholder="t(`${KEY}.fields.nameArPlaceholder`)"
                    @update:model-value="editor.setField('name_ar', $event)"
                  />
                  <p v-if="editor.errors.name_ar" class="field__error">
                    {{ editor.errors.name_ar }}
                  </p>
                </div>

                <div class="field">
                  <label class="field__label" :for="`${uid}-name-en`">{{
                    t(`${KEY}.fields.nameEn`)
                  }}</label>
                  <SettingsInput
                    :disabled="editor.readOnly"
                    icon="bi bi-translate"
                    :input-id="`${uid}-name-en`"
                    :invalid="Boolean(editor.errors.name_en)"
                    :model-value="editor.draft.name_en"
                    :placeholder="t(`${KEY}.fields.nameEnPlaceholder`)"
                    @update:model-value="editor.setField('name_en', $event)"
                  />
                  <p v-if="editor.errors.name_en" class="field__error">
                    {{ editor.errors.name_en }}
                  </p>
                </div>
              </div>
            </section>

            <section class="se__section">
              <div class="se__sec-head">
                <h3 class="se__sec-title">{{ t(`${KEY}.sections.offering`) }}</h3>
                <p class="se__sec-hint">{{ t(`${KEY}.sections.offeringHint`) }}</p>
              </div>

              <SettingsSwitch
                :disabled="editor.readOnly"
                :label="t(`${KEY}.fields.isActive`)"
                :model-value="editor.draft.is_active"
                @update:model-value="editor.setField('is_active', $event)"
              />

              <dl v-if="editor.view" class="facts">
                <div class="facts__cell">
                  <dt>{{ t(`${KEY}.facts.staff`) }}</dt>
                  <dd>{{ editor.staff.instructors }}</dd>
                </div>
                <div class="facts__cell">
                  <dt>{{ t(`${KEY}.facts.active`) }}</dt>
                  <dd>{{ editor.staff.active }}</dd>
                </div>
                <div class="facts__cell">
                  <dt>{{ t(`${KEY}.facts.sections`) }}</dt>
                  <dd>{{ editor.staff.sections }}</dd>
                </div>
                <div class="facts__cell">
                  <dt>{{ t(`${KEY}.facts.lectures`) }}</dt>
                  <dd>{{ editor.staff.lectures }}</dd>
                </div>
              </dl>

              <p
                v-for="notice in editor.notices"
                :key="notice.key"
                class="se__notice"
                :class="`se__notice--${notice.tone}`"
              >
                <i :class="NOTICE_ICONS[notice.tone]" aria-hidden="true"></i>
                {{ t(`${KEY}.notices.${notice.key}`, { count: notice.count ?? 0 }) }}
              </p>
            </section>
          </div>

          <footer class="se__foot">
            <transition name="foot" mode="out-in">
              <div
                v-if="editor.confirmingDiscard"
                key="discard"
                class="se__foot-row se__foot-row--warn"
              >
                <p class="se__status">
                  <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                  {{ t(`${KEY}.discardText`) }}
                </p>
                <div class="se__foot-actions">
                  <AppActionButton variant="quiet" @click="editor.keepEditing()">
                    {{ t(`${KEY}.keepEditing`) }}
                  </AppActionButton>
                  <AppActionButton
                    icon="bi bi-arrow-counterclockwise"
                    variant="danger"
                    @click="editor.discard()"
                  >
                    {{ t(`${KEY}.discard`) }}
                  </AppActionButton>
                </div>
              </div>

              <div v-else key="main" class="se__foot-row">
                <p class="se__status" role="status" aria-live="polite">
                  <template v-if="editor.serverError">
                    <span class="se__error">
                      <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>
                      {{ editor.serverError }}
                    </span>
                  </template>
                  <template v-else-if="editor.readOnly">
                    <i class="bi bi-eye" aria-hidden="true"></i>
                    {{ t(`${KEY}.viewOnlyHint`) }}
                  </template>
                  <template v-else-if="editor.dirty">
                    <span class="se__dot" aria-hidden="true"></span>
                    {{ t(`${KEY}.unsaved`) }}
                  </template>
                  <template v-else-if="editor.mode === 'edit'">{{
                    t(`${KEY}.noChanges`)
                  }}</template>
                </p>

                <div class="se__foot-actions">
                  <AppActionButton variant="quiet" @click="editor.requestClose()">
                    {{ editor.readOnly ? t(`${KEY}.close`) : t(`${KEY}.cancel`) }}
                  </AppActionButton>
                  <AppActionButton
                    v-if="!editor.readOnly"
                    icon="bi bi-check2"
                    :loading="editor.saving"
                    variant="primary"
                    @click="editor.save()"
                  >
                    {{ saveLabel }}
                  </AppActionButton>
                </div>
              </div>
            </transition>
          </footer>
        </aside>
      </div>
    </transition>
  </Teleport>
</template>

<script setup>
import { computed, nextTick, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppActionButton from '@/components/common/AppActionButton.vue'
import SettingsInput from '@/features/user-settings/ui/components/SettingsInput.vue'
import SettingsSwitch from '@/features/user-settings/ui/components/SettingsSwitch.vue'

const KEY = 'pages.specialitiesManagement.editor'

const NOTICE_ICONS = {
  hard: 'bi bi-exclamation-octagon-fill',
  warn: 'bi bi-exclamation-triangle-fill',
  info: 'bi bi-info-circle-fill',
}

const props = defineProps({
  /** The reactive object returned by useSpecialityEditor. */
  editor: { type: Object, required: true },
})

const { t, locale } = useI18n()
const uid = `se-${Math.random().toString(36).slice(2, 8)}`
const titleId = `${uid}-title`
const panelEl = ref(null)
let lastFocused = null

const previewName = computed(() => {
  const draft = props.editor.draft
  const name =
    locale.value === 'ar' ? draft.name_ar || draft.name_en : draft.name_en || draft.name_ar
  return String(name || '').trim() || t(`${KEY}.untitled`)
})

const initials = computed(() => {
  const source = String(props.editor.draft.code || previewName.value || '?')
  return (
    source
      .replace(/[^\p{L}\p{N}]/gu, '')
      .slice(0, 2)
      .toUpperCase() || '?'
  )
})

const saveLabel = computed(() => {
  if (props.editor.saving) return t(`${KEY}.saving`)
  return props.editor.mode === 'edit' ? t(`${KEY}.save`) : t(`${KEY}.create`)
})

/* ---- Focus stays inside the panel while it is open ---------------------------------- */

const FOCUSABLE =
  'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'

watch(
  () => props.editor.open,
  (open) => {
    if (open) lastFocused = document.activeElement
  },
)

async function focusFirst() {
  await nextTick()
  const first = panelEl.value?.querySelector(FOCUSABLE)
  ;(first ?? panelEl.value)?.focus()
}

function restoreFocus() {
  if (lastFocused instanceof HTMLElement) lastFocused.focus()
  lastFocused = null
}

function trapTab(event) {
  const nodes = [...(panelEl.value?.querySelectorAll(FOCUSABLE) ?? [])]
  if (!nodes.length) return
  const first = nodes[0]
  const last = nodes[nodes.length - 1]
  if (event.shiftKey && document.activeElement === first) {
    event.preventDefault()
    last.focus()
  } else if (!event.shiftKey && document.activeElement === last) {
    event.preventDefault()
    first.focus()
  }
}
</script>

<style scoped>
.se {
  position: fixed;
  inset: 0;
  z-index: 1200;
  display: flex;
  justify-content: flex-end;
}

.se__scrim {
  position: absolute;
  inset: 0;
  background: color-mix(in srgb, #0f172a 45%, transparent);
  backdrop-filter: blur(3px);
}

.se__panel {
  position: relative;
  display: flex;
  flex-direction: column;
  width: min(560px, 100%);
  height: 100%;
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-xl);
  outline: none;
}

/* ---- Head ------------------------------------------------------------------------- */

.se__head {
  position: relative;
  flex: none;
  padding: 20px 22px 18px;
  overflow: hidden;
  background: linear-gradient(135deg, #f5f3ff, #ede9fe 55%, #ddd6fe);
  border-bottom: 1px solid var(--ot-border-soft);
}

.se__cover {
  position: absolute;
  inset: 0;
  pointer-events: none;
}

.se__orb {
  position: absolute;
  inset-block-start: -70px;
  inset-inline-end: -40px;
  width: 210px;
  height: 210px;
  border-radius: 50%;
  background: radial-gradient(circle at 35% 35%, rgba(124, 58, 237, 0.26), transparent 68%);
  filter: blur(6px);
  animation: float 11s var(--ot-ease-in-out) infinite;
}

@keyframes float {
  50% {
    transform: translate3d(-14px, 12px, 0) scale(1.07);
  }
}

.se__mesh {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(color-mix(in srgb, #6d28d9 9%, transparent) 1px, transparent 1px),
    linear-gradient(90deg, color-mix(in srgb, #6d28d9 9%, transparent) 1px, transparent 1px);
  background-size: 26px 26px;
  mask-image: radial-gradient(circle at 82% 10%, #000, transparent 72%);
}

.se__head-row {
  position: relative;
  display: flex;
  align-items: flex-start;
  gap: 14px;
}

.se__badge {
  flex: none;
  display: grid;
  place-items: center;
  width: 48px;
  height: 48px;
  border-radius: var(--ot-r-md);
  background: linear-gradient(145deg, #a78bfa, #6d28d9);
  box-shadow:
    inset 0 1px 0 color-mix(in srgb, #fff 45%, transparent),
    0 8px 18px rgba(109, 40, 217, 0.3);
  color: #fff;
  font-size: 1rem;
  font-weight: 900;
}

.se__titles {
  flex: 1;
  min-width: 0;
}

.se__eyebrow {
  margin: 0 0 2px;
  font-size: 0.66rem;
  font-weight: 800;
  letter-spacing: 0.06em;
  text-transform: uppercase;
  color: #6d28d9;
}

.se__title {
  margin: 0 0 7px;
  font-size: var(--ot-t-lg);
  font-weight: 900;
  color: #2e1065;
  overflow-wrap: anywhere;
}

.se__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.se__chip {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  height: 22px;
  padding: 0 9px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, #fff 70%, transparent);
  color: #5b21b6;
  font-size: 0.66rem;
  font-weight: 700;
  white-space: nowrap;
}

.se__chip i {
  font-size: 10px;
}

.se__chip--view {
  background: color-mix(in srgb, #2e1065 12%, transparent);
}

.se__close {
  flex: none;
  display: grid;
  place-items: center;
  width: 32px;
  height: 32px;
  border: none;
  border-radius: 9px;
  background: color-mix(in srgb, #fff 60%, transparent);
  color: #5b21b6;
  font-size: 13px;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease-spring);
}

.se__close:hover {
  background: #fff;
  transform: rotate(90deg);
}

.se__close:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

/* ---- Body ------------------------------------------------------------------------- */

.se__body {
  flex: 1;
  min-height: 0;
  overflow-y: auto;
  padding: 0 22px 20px;
}

.se__section {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 14px;
  padding: 18px 0;
  border-top: 1px solid var(--ot-border-soft);
}

.se__section--first {
  border-top: none;
}

.se__sec-head {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 2px;
}

.se__sec-title {
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
}

.se__sec-hint {
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  line-height: 1.5;
}

.se__grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 14px;
}

@media (max-width: 600px) {
  .se__grid {
    grid-template-columns: minmax(0, 1fr);
  }
}

.field {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 6px;
  min-width: 0;
}

.field__label {
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text);
}

.field__hint {
  margin: 0;
  font-size: 0.66rem;
  color: var(--ot-text-faint);
}

.field__error {
  margin: 0;
  font-size: 0.66rem;
  font-weight: 700;
  color: #be123c;
}

/* ---- Facts and notices ----------------------------------------------------------- */

.facts {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 1px;
  margin: 0;
  border-radius: var(--ot-r-lg);
  background: var(--ot-border-soft);
  overflow: hidden;
}

.facts__cell {
  padding: 10px 12px;
  background: var(--ot-surface-2);
}

.facts__cell dt {
  font-size: 0.62rem;
  font-weight: 700;
  color: var(--ot-text-faint);
}

.facts__cell dd {
  margin: 2px 0 0;
  font-size: var(--ot-t-md);
  font-weight: 900;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

@media (max-width: 480px) {
  .facts {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

.se__notice {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  margin: 0;
  padding: 9px 12px;
  border-radius: var(--ot-r-md);
  font-size: var(--ot-t-xs);
  font-weight: 700;
  line-height: 1.5;
}

.se__notice i {
  margin-top: 2px;
  font-size: 12px;
}

.se__notice--hard {
  background: color-mix(in srgb, var(--ot-danger) 10%, transparent);
  color: #be123c;
}

.se__notice--warn {
  background: color-mix(in srgb, var(--ot-amber) 13%, transparent);
  color: #92400e;
}

.se__notice--info {
  background: color-mix(in srgb, #7c3aed 10%, transparent);
  color: #5b21b6;
}

/* ---- Foot ------------------------------------------------------------------------- */

.se__foot {
  flex: none;
  padding: 12px 22px;
  border-top: 1px solid var(--ot-border-soft);
  background: var(--ot-surface-2);
}

.se__foot-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 14px;
}

.se__foot-row--warn {
  flex-wrap: wrap;
}

.se__status {
  display: flex;
  align-items: center;
  gap: 7px;
  margin: 0;
  min-width: 0;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text-muted);
}

.se__error {
  display: flex;
  align-items: flex-start;
  gap: 7px;
  color: #be123c;
  line-height: 1.45;
}

.se__dot {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: #7c3aed;
  animation: pulse 1.7s var(--ot-ease-in-out) infinite;
}

@keyframes pulse {
  50% {
    opacity: 0.35;
  }
}

.se__foot-actions {
  display: flex;
  align-items: center;
  gap: 8px;
}

@media (max-width: 480px) {
  .se__foot-row {
    flex-wrap: wrap;
  }

  .se__foot-actions {
    margin-inline-start: auto;
  }
}

/* ---- Motion ----------------------------------------------------------------------- */

.drawer-enter-active .se__panel,
.drawer-leave-active .se__panel {
  transition: transform var(--ot-d-base) var(--ot-ease-out);
}

.drawer-enter-active .se__scrim,
.drawer-leave-active .se__scrim {
  transition: opacity var(--ot-d-base) var(--ot-ease);
}

.drawer-enter-from .se__panel,
.drawer-leave-to .se__panel {
  transform: translateX(100%);
}

html[dir='rtl'] .drawer-enter-from .se__panel,
html[dir='rtl'] .drawer-leave-to .se__panel {
  transform: translateX(-100%);
}

.drawer-enter-from .se__scrim,
.drawer-leave-to .se__scrim {
  opacity: 0;
}

.foot-enter-active,
.foot-leave-active {
  transition:
    opacity var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease);
}

.foot-enter-from,
.foot-leave-to {
  opacity: 0;
  transform: translateY(4px);
}

@media (prefers-reduced-motion: reduce) {
  .se__orb,
  .se__dot {
    animation: none;
  }

  .drawer-enter-active .se__panel,
  .drawer-leave-active .se__panel {
    transition: none;
  }
}
</style>
