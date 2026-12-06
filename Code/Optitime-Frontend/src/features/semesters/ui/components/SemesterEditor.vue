<template>
  <Teleport to="body">
    <transition name="drawer" @after-enter="focusFirst" @after-leave="restoreFocus">
      <div
        v-if="editor.open"
        class="me"
        @keydown.esc.stop="editor.requestClose()"
        @keydown.tab="trapTab"
      >
        <div class="me__scrim" aria-hidden="true" @click="editor.requestClose()"></div>

        <aside
          ref="panelEl"
          class="me__panel"
          role="dialog"
          aria-modal="true"
          :aria-labelledby="titleId"
          tabindex="-1"
        >
          <header class="me__head">
            <span class="me__cover" aria-hidden="true">
              <span class="me__orb"></span>
              <span class="me__mesh"></span>
            </span>

            <div class="me__head-row">
              <span class="me__badge" aria-hidden="true">
                <i class="bi bi-calendar3"></i>
              </span>
              <div class="me__titles">
                <p class="me__eyebrow">{{ t(`${KEY}.titles.${editor.mode}`) }}</p>
                <h2 :id="titleId" class="me__title">{{ previewName }}</h2>
                <div class="me__chips">
                  <span v-if="editor.term.days" class="me__chip">
                    <i class="bi bi-calendar-range" aria-hidden="true"></i>
                    {{ t(`${KEY}.chips.length`, { count: editor.term.weeks }) }}
                  </span>
                  <span v-if="editor.holds.lectures" class="me__chip">
                    <i class="bi bi-grid-3x3-gap" aria-hidden="true"></i>
                    {{ t(`${KEY}.chips.lectures`, { count: editor.holds.lectures }) }}
                  </span>
                  <span v-if="editor.draft.is_active" class="me__chip me__chip--current">
                    <i class="bi bi-pin-angle-fill" aria-hidden="true"></i>
                    {{ t(`${KEY}.chips.current`) }}
                  </span>
                  <span v-if="editor.readOnly" class="me__chip me__chip--view">
                    <i class="bi bi-eye" aria-hidden="true"></i>
                    {{ t(`${KEY}.viewOnly`) }}
                  </span>
                </div>
              </div>
              <button
                type="button"
                class="me__close"
                :aria-label="t(`${KEY}.close`)"
                @click="editor.requestClose()"
              >
                <i class="bi bi-x-lg" aria-hidden="true"></i>
              </button>
            </div>
          </header>

          <div class="me__body">
            <section class="me__section me__section--first">
              <div class="me__sec-head">
                <h3 class="me__sec-title">{{ t(`${KEY}.sections.identity`) }}</h3>
                <p class="me__sec-hint">{{ t(`${KEY}.sections.identityHint`) }}</p>
              </div>

              <div class="field">
                <label class="field__label" :for="`${uid}-name`">{{
                  t(`${KEY}.fields.name`)
                }}</label>
                <SettingsInput
                  :disabled="editor.readOnly"
                  icon="bi bi-bookmark"
                  :input-id="`${uid}-name`"
                  :invalid="Boolean(editor.errors.name)"
                  :model-value="editor.draft.name"
                  :placeholder="t(`${KEY}.fields.namePlaceholder`)"
                  @update:model-value="editor.setField('name', $event)"
                />
                <p v-if="editor.errors.name" class="field__error">{{ editor.errors.name }}</p>
              </div>

              <div class="me__grid">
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

                <div class="field">
                  <label class="field__label" :for="`${uid}-year`">{{
                    t(`${KEY}.fields.academicYear`)
                  }}</label>
                  <SettingsInput
                    :disabled="editor.readOnly"
                    icon="bi bi-mortarboard"
                    :input-id="`${uid}-year`"
                    :invalid="Boolean(editor.errors.academic_year)"
                    :model-value="editor.draft.academic_year"
                    :placeholder="t(`${KEY}.fields.academicYearPlaceholder`)"
                    @update:model-value="editor.setField('academic_year', $event)"
                  />
                  <p v-if="editor.errors.academic_year" class="field__error">
                    {{ editor.errors.academic_year }}
                  </p>
                </div>
              </div>
            </section>

            <section class="me__section">
              <div class="me__sec-head">
                <h3 class="me__sec-title">{{ t(`${KEY}.sections.dates`) }}</h3>
                <p class="me__sec-hint">{{ t(`${KEY}.sections.datesHint`) }}</p>
              </div>

              <div class="me__grid">
                <div class="field">
                  <label class="field__label" :for="`${uid}-start`">{{
                    t(`${KEY}.fields.startDate`)
                  }}</label>
                  <SettingsInput
                    :disabled="editor.readOnly"
                    icon="bi bi-calendar-event"
                    :input-id="`${uid}-start`"
                    :invalid="Boolean(editor.errors.start_date)"
                    :model-value="editor.draft.start_date"
                    type="date"
                    @update:model-value="editor.setField('start_date', $event)"
                  />
                  <p v-if="editor.errors.start_date" class="field__error">
                    {{ editor.errors.start_date }}
                  </p>
                </div>

                <div class="field">
                  <label class="field__label" :for="`${uid}-end`">{{
                    t(`${KEY}.fields.endDate`)
                  }}</label>
                  <SettingsInput
                    :disabled="editor.readOnly"
                    icon="bi bi-calendar-check"
                    :input-id="`${uid}-end`"
                    :invalid="Boolean(editor.errors.end_date)"
                    :model-value="editor.draft.end_date"
                    type="date"
                    @update:model-value="editor.setField('end_date', $event)"
                  />
                  <p v-if="editor.errors.end_date" class="field__error">
                    {{ editor.errors.end_date }}
                  </p>
                </div>
              </div>

              <p v-if="editor.term.days" class="field__hint me__after">
                {{
                  t(`${KEY}.fields.lengthHint`, {
                    days: editor.term.days,
                    weeks: editor.term.weeks,
                  })
                }}
              </p>
            </section>

            <section class="me__section">
              <div class="me__sec-head">
                <h3 class="me__sec-title">{{ t(`${KEY}.sections.current`) }}</h3>
                <p class="me__sec-hint">{{ t(`${KEY}.sections.currentHint`) }}</p>
              </div>

              <SettingsSwitch
                :disabled="editor.readOnly"
                :label="t(`${KEY}.fields.isCurrent`)"
                :model-value="editor.draft.is_active"
                @update:model-value="editor.setField('is_active', $event)"
              />

              <dl v-if="editor.view" class="facts">
                <div class="facts__cell">
                  <dt>{{ t(`${KEY}.facts.offerings`) }}</dt>
                  <dd>{{ editor.holds.offerings }}</dd>
                </div>
                <div class="facts__cell">
                  <dt>{{ t(`${KEY}.facts.plans`) }}</dt>
                  <dd>{{ editor.holds.plans }}</dd>
                </div>
                <div class="facts__cell">
                  <dt>{{ t(`${KEY}.facts.lectures`) }}</dt>
                  <dd>{{ editor.holds.lectures }}</dd>
                </div>
                <div class="facts__cell">
                  <dt>{{ t(`${KEY}.facts.graded`) }}</dt>
                  <dd>{{ editor.holds.graded }}</dd>
                </div>
              </dl>

              <p
                v-for="notice in editor.notices"
                :key="notice.key"
                class="me__notice"
                :class="`me__notice--${notice.tone}`"
              >
                <i :class="NOTICE_ICONS[notice.tone]" aria-hidden="true"></i>
                {{
                  t(`${KEY}.notices.${notice.key}`, {
                    count: notice.count ?? 0,
                    code: notice.code ?? '',
                  })
                }}
              </p>
            </section>
          </div>

          <footer class="me__foot">
            <transition name="foot" mode="out-in">
              <div
                v-if="editor.confirmingDiscard"
                key="discard"
                class="me__foot-row me__foot-row--warn"
              >
                <p class="me__status">
                  <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                  {{ t(`${KEY}.discardText`) }}
                </p>
                <div class="me__foot-actions">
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

              <div v-else key="main" class="me__foot-row">
                <p class="me__status" role="status" aria-live="polite">
                  <template v-if="editor.serverError">
                    <span class="me__error">
                      <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>
                      {{ editor.serverError }}
                    </span>
                  </template>
                  <template v-else-if="editor.readOnly">
                    <i class="bi bi-eye" aria-hidden="true"></i>
                    {{ t(`${KEY}.viewOnlyHint`) }}
                  </template>
                  <template v-else-if="editor.dirty">
                    <span class="me__dot" aria-hidden="true"></span>
                    {{ t(`${KEY}.unsaved`) }}
                  </template>
                  <template v-else-if="editor.mode === 'edit'">{{
                    t(`${KEY}.noChanges`)
                  }}</template>
                </p>

                <div class="me__foot-actions">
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

const KEY = 'pages.semestersManagement.editor'

const NOTICE_ICONS = {
  hard: 'bi bi-exclamation-octagon-fill',
  warn: 'bi bi-exclamation-triangle-fill',
  info: 'bi bi-info-circle-fill',
}

const props = defineProps({
  /** The reactive object returned by useSemesterEditor. */
  editor: { type: Object, required: true },
})

const { t } = useI18n()
const uid = `me-${Math.random().toString(36).slice(2, 8)}`
const titleId = `${uid}-title`
const panelEl = ref(null)
let lastFocused = null

const previewName = computed(
  () => String(props.editor.draft.name || '').trim() || t(`${KEY}.untitled`),
)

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
.me {
  position: fixed;
  inset: 0;
  z-index: 1200;
  display: flex;
  justify-content: flex-end;
}

.me__scrim {
  position: absolute;
  inset: 0;
  background: color-mix(in srgb, #0f172a 45%, transparent);
  backdrop-filter: blur(3px);
}

.me__panel {
  position: relative;
  display: flex;
  flex-direction: column;
  width: min(580px, 100%);
  height: 100%;
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-xl);
  outline: none;
}

/* ---- Head ------------------------------------------------------------------------- */

.me__head {
  position: relative;
  flex: none;
  padding: 20px 22px 18px;
  overflow: hidden;
  background: linear-gradient(135deg, #f0fdfa, #ccfbf1 55%, #99f6e4);
  border-bottom: 1px solid var(--ot-border-soft);
}

.me__cover {
  position: absolute;
  inset: 0;
  pointer-events: none;
}

.me__orb {
  position: absolute;
  inset-block-start: -70px;
  inset-inline-end: -40px;
  width: 210px;
  height: 210px;
  border-radius: 50%;
  background: radial-gradient(circle at 35% 35%, rgba(13, 148, 136, 0.26), transparent 68%);
  filter: blur(6px);
  animation: float 11s var(--ot-ease-in-out) infinite;
}

@keyframes float {
  50% {
    transform: translate3d(-14px, 12px, 0) scale(1.07);
  }
}

.me__mesh {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(color-mix(in srgb, #0f766e 9%, transparent) 1px, transparent 1px),
    linear-gradient(90deg, color-mix(in srgb, #0f766e 9%, transparent) 1px, transparent 1px);
  background-size: 26px 26px;
  mask-image: radial-gradient(circle at 82% 10%, #000, transparent 72%);
}

.me__head-row {
  position: relative;
  display: flex;
  align-items: flex-start;
  gap: 14px;
}

.me__badge {
  flex: none;
  display: grid;
  place-items: center;
  width: 48px;
  height: 48px;
  border-radius: var(--ot-r-md);
  background: linear-gradient(145deg, #5eead4, #0f766e);
  box-shadow:
    inset 0 1px 0 color-mix(in srgb, #fff 45%, transparent),
    0 8px 18px rgba(15, 118, 110, 0.28);
  color: #fff;
  font-size: 20px;
}

.me__titles {
  flex: 1;
  min-width: 0;
}

.me__eyebrow {
  margin: 0 0 2px;
  font-size: 0.66rem;
  font-weight: 800;
  letter-spacing: 0.06em;
  text-transform: uppercase;
  color: #0f766e;
}

.me__title {
  margin: 0 0 7px;
  font-size: var(--ot-t-lg);
  font-weight: 900;
  color: #042f2e;
  overflow-wrap: anywhere;
}

.me__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.me__chip {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  height: 22px;
  padding: 0 9px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, #fff 70%, transparent);
  color: #115e59;
  font-size: 0.66rem;
  font-weight: 700;
  white-space: nowrap;
}

.me__chip i {
  font-size: 10px;
}

.me__chip--current {
  background: color-mix(in srgb, #0d9488 22%, #fff);
  color: #134e4a;
}

.me__chip--view {
  background: color-mix(in srgb, #042f2e 12%, transparent);
}

.me__close {
  flex: none;
  display: grid;
  place-items: center;
  width: 32px;
  height: 32px;
  border: none;
  border-radius: 9px;
  background: color-mix(in srgb, #fff 60%, transparent);
  color: #115e59;
  font-size: 13px;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease-spring);
}

.me__close:hover {
  background: #fff;
  transform: rotate(90deg);
}

.me__close:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

/* ---- Body ------------------------------------------------------------------------- */

.me__body {
  flex: 1;
  min-height: 0;
  overflow-y: auto;
  padding: 0 22px 20px;
}

.me__section {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 14px;
  padding: 18px 0;
  border-top: 1px solid var(--ot-border-soft);
}

.me__section--first {
  border-top: none;
}

.me__sec-head {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 2px;
}

.me__sec-title {
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
}

.me__sec-hint {
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  line-height: 1.5;
}

.me__grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 14px;
}

.me__after {
  margin-top: -4px !important;
}

@media (max-width: 600px) {
  .me__grid {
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

.me__notice {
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

.me__notice i {
  margin-top: 2px;
  font-size: 12px;
}

.me__notice--hard {
  background: color-mix(in srgb, var(--ot-danger) 10%, transparent);
  color: #be123c;
}

.me__notice--warn {
  background: color-mix(in srgb, var(--ot-amber) 13%, transparent);
  color: #92400e;
}

.me__notice--info {
  background: color-mix(in srgb, #0d9488 10%, transparent);
  color: #115e59;
}

/* ---- Foot ------------------------------------------------------------------------- */

.me__foot {
  flex: none;
  padding: 12px 22px;
  border-top: 1px solid var(--ot-border-soft);
  background: var(--ot-surface-2);
}

.me__foot-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 14px;
}

.me__foot-row--warn {
  flex-wrap: wrap;
}

.me__status {
  display: flex;
  align-items: center;
  gap: 7px;
  margin: 0;
  min-width: 0;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text-muted);
}

.me__error {
  display: flex;
  align-items: flex-start;
  gap: 7px;
  color: #be123c;
  line-height: 1.45;
}

.me__dot {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: #0d9488;
  animation: pulse 1.7s var(--ot-ease-in-out) infinite;
}

@keyframes pulse {
  50% {
    opacity: 0.35;
  }
}

.me__foot-actions {
  display: flex;
  align-items: center;
  gap: 8px;
}

@media (max-width: 480px) {
  .me__foot-row {
    flex-wrap: wrap;
  }

  .me__foot-actions {
    margin-inline-start: auto;
  }
}

/* ---- Motion ----------------------------------------------------------------------- */

.drawer-enter-active .me__panel,
.drawer-leave-active .me__panel {
  transition: transform var(--ot-d-base) var(--ot-ease-out);
}

.drawer-enter-active .me__scrim,
.drawer-leave-active .me__scrim {
  transition: opacity var(--ot-d-base) var(--ot-ease);
}

.drawer-enter-from .me__panel,
.drawer-leave-to .me__panel {
  transform: translateX(100%);
}

html[dir='rtl'] .drawer-enter-from .me__panel,
html[dir='rtl'] .drawer-leave-to .me__panel {
  transform: translateX(-100%);
}

.drawer-enter-from .me__scrim,
.drawer-leave-to .me__scrim {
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
  .me__orb,
  .me__dot {
    animation: none;
  }

  .drawer-enter-active .me__panel,
  .drawer-leave-active .me__panel {
    transition: none;
  }
}
</style>
