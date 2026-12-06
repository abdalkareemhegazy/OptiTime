<template>
  <Teleport to="body">
    <transition name="drawer" @after-enter="focusFirst" @after-leave="restoreFocus">
      <div
        v-if="editor.open"
        class="oe"
        @keydown.esc.stop="editor.requestClose()"
        @keydown.tab="trapTab"
      >
        <div class="oe__scrim" aria-hidden="true" @click="editor.requestClose()"></div>

        <aside
          ref="panelEl"
          class="oe__panel"
          role="dialog"
          aria-modal="true"
          :aria-labelledby="titleId"
          :style="{ '--tone': color }"
          tabindex="-1"
        >
          <header class="oe__head">
            <span class="oe__cover" aria-hidden="true">
              <span class="oe__orb"></span>
              <span class="oe__mesh"></span>
            </span>

            <div class="oe__head-row">
              <OrgEmblem
                :color="color"
                :fallback-icon="editor.isFaculty ? 'bi bi-bank' : 'bi bi-diagram-2'"
                :icon="editor.draft.icon_url"
                :initials="initials"
                lifted
                size="lg"
              />
              <div class="oe__titles">
                <p class="oe__eyebrow">{{ t(`${KEY}.titles.${editor.kind}.${editor.mode}`) }}</p>
                <h2 :id="titleId" class="oe__title">{{ previewName }}</h2>
                <div class="oe__chips">
                  <code v-if="editor.draft.code" class="oe__code" dir="ltr">{{
                    editor.draft.code
                  }}</code>
                  <span v-if="parentName" class="oe__chip">
                    <i class="bi bi-bank" aria-hidden="true"></i>
                    {{ parentName }}
                  </span>
                  <span v-if="editor.entity" class="oe__chip">
                    <i class="bi bi-journal-bookmark" aria-hidden="true"></i>
                    {{ t(`${PAGE}.metrics.courses`) }} {{ editor.entity.courses_count ?? 0 }}
                  </span>
                  <span v-if="editor.entity" class="oe__chip">
                    <i class="bi bi-people" aria-hidden="true"></i>
                    {{ t(`${PAGE}.metrics.members`) }} {{ editor.entity.members_count ?? 0 }}
                  </span>
                  <span v-if="editor.readOnly" class="oe__chip oe__chip--view">
                    <i class="bi bi-eye" aria-hidden="true"></i>
                    {{ t(`${KEY}.viewOnly`) }}
                  </span>
                </div>
              </div>
              <button
                type="button"
                class="oe__close"
                :aria-label="t(`${KEY}.close`)"
                @click="editor.requestClose()"
              >
                <i class="bi bi-x-lg" aria-hidden="true"></i>
              </button>
            </div>
          </header>

          <div class="oe__body">
            <!-- Identity -->
            <section class="oe__section">
              <div class="oe__sec-head">
                <h3 class="oe__sec-title">{{ t(`${KEY}.sections.identity`) }}</h3>
                <p class="oe__sec-hint">{{ t(`${KEY}.sections.identityHint`) }}</p>
              </div>

              <div class="oe__grid">
                <div class="field">
                  <label class="field__label" :for="`${uid}-name-ar`">{{
                    t(`${KEY}.fields.nameAr`)
                  }}</label>
                  <SettingsInput
                    dir="rtl"
                    :disabled="editor.readOnly"
                    icon="bi bi-translate"
                    :input-id="`${uid}-name-ar`"
                    :invalid="Boolean(editor.errors.name_ar)"
                    :model-value="editor.draft.name_ar"
                    :placeholder="t(`${KEY}.fields.nameArPlaceholder.${editor.kind}`)"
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
                    dir="ltr"
                    :disabled="editor.readOnly"
                    icon="bi bi-fonts"
                    :input-id="`${uid}-name-en`"
                    :invalid="Boolean(editor.errors.name_en)"
                    :model-value="editor.draft.name_en"
                    :placeholder="t(`${KEY}.fields.nameEnPlaceholder.${editor.kind}`)"
                    @update:model-value="editor.setField('name_en', $event)"
                  />
                  <p v-if="editor.errors.name_en" class="field__error">
                    {{ editor.errors.name_en }}
                  </p>
                </div>

                <div class="field field--full">
                  <label class="field__label" :for="`${uid}-code`">{{
                    t(`${KEY}.fields.code`)
                  }}</label>
                  <SettingsInput
                    dir="ltr"
                    :disabled="editor.readOnly"
                    icon="bi bi-hash"
                    :input-id="`${uid}-code`"
                    :invalid="Boolean(editor.errors.code)"
                    :model-value="editor.draft.code"
                    placeholder="applied_sciences"
                    @update:model-value="editor.setField('code', $event)"
                  />
                  <p v-if="editor.errors.code" class="field__error">{{ editor.errors.code }}</p>
                  <p v-else class="field__hint">{{ t(`${KEY}.fields.codeHint`) }}</p>
                </div>

                <!-- Which faculty a department belongs to; changing it moves it. -->
                <div v-if="!editor.isFaculty" class="field field--full">
                  <label class="field__label" :for="`${uid}-faculty`">{{
                    t(`${KEY}.fields.faculty`)
                  }}</label>
                  <div class="select" :class="{ 'is-invalid': Boolean(editor.errors.faculty_id) }">
                    <i class="bi bi-bank select__icon" aria-hidden="true"></i>
                    <select
                      :id="`${uid}-faculty`"
                      class="select__field"
                      :disabled="editor.readOnly"
                      :value="editor.draft.faculty_id"
                      @change="editor.setField('faculty_id', $event.target.value)"
                    >
                      <option v-if="!editor.draft.faculty_id" value="">
                        {{ t(`${KEY}.fields.facultyPlaceholder`) }}
                      </option>
                      <option v-for="faculty in faculties" :key="faculty.id" :value="faculty.id">
                        {{ facultyName(faculty) }}
                      </option>
                    </select>
                    <i class="bi bi-chevron-down select__chev" aria-hidden="true"></i>
                  </div>
                  <p v-if="editor.errors.faculty_id" class="field__error">
                    {{ editor.errors.faculty_id }}
                  </p>
                  <p v-else-if="editor.movingFaculty" class="field__note">
                    <i class="bi bi-arrow-left-right" aria-hidden="true"></i>
                    {{ t(`${KEY}.fields.facultyMoving`) }}
                  </p>
                  <p v-else class="field__hint">{{ t(`${KEY}.fields.facultyHint`) }}</p>
                </div>

                <div v-if="editor.isFaculty" class="field field--full">
                  <span class="field__label">{{ t(`${KEY}.fields.color`) }}</span>
                  <AppSwatchPicker
                    :custom-label="t(`${KEY}.fields.colorCustom`)"
                    :disabled="editor.readOnly"
                    :label="t(`${KEY}.fields.color`)"
                    :model-value="editor.draft.color"
                    :palette="ORG_PALETTE"
                    @update:model-value="editor.setField('color', $event)"
                  />
                  <p class="field__hint">{{ t(`${KEY}.fields.colorHint`) }}</p>
                </div>

                <div class="field field--full">
                  <span class="field__label">{{ t(`${KEY}.fields.icon`) }}</span>
                  <OrgIconField
                    :color="color"
                    :disabled="editor.readOnly"
                    :initials="initials"
                    :model-value="editor.draft.icon_url"
                    @update:model-value="editor.setField('icon_url', $event)"
                  />
                </div>
              </div>
            </section>

            <!-- Study plan (faculties only) -->
            <section v-if="editor.isFaculty" class="oe__section">
              <div class="oe__sec-head">
                <h3 class="oe__sec-title">{{ t(`${KEY}.sections.plan`) }}</h3>
                <p class="oe__sec-hint">{{ t(`${KEY}.sections.planHint`) }}</p>
              </div>

              <div class="oe__grid">
                <div class="field">
                  <label class="field__label" :for="`${uid}-years`">{{
                    t(`${KEY}.fields.years`)
                  }}</label>
                  <SettingsInput
                    :disabled="editor.readOnly"
                    icon="bi bi-layers"
                    :input-id="`${uid}-years`"
                    :invalid="Boolean(editor.errors.studying_level)"
                    :model-value="String(editor.draft.studying_level ?? '')"
                    type="number"
                    @update:model-value="editor.setField('studying_level', $event)"
                  />
                  <p v-if="editor.errors.studying_level" class="field__error">
                    {{ editor.errors.studying_level }}
                  </p>
                  <p v-else class="field__hint">{{ t(`${KEY}.fields.yearsHint`) }}</p>
                </div>

                <div class="field">
                  <label class="field__label" :for="`${uid}-hours`">{{
                    t(`${KEY}.fields.hours`)
                  }}</label>
                  <SettingsInput
                    :disabled="editor.readOnly"
                    icon="bi bi-mortarboard"
                    :input-id="`${uid}-hours`"
                    :invalid="Boolean(editor.errors.graduation_hours)"
                    :model-value="String(editor.draft.graduation_hours ?? '')"
                    type="number"
                    @update:model-value="editor.setField('graduation_hours', $event)"
                  />
                  <p v-if="editor.errors.graduation_hours" class="field__error">
                    {{ editor.errors.graduation_hours }}
                  </p>
                  <p v-else class="field__hint">{{ t(`${KEY}.fields.hoursHint`) }}</p>
                </div>
              </div>
            </section>

            <!-- Status -->
            <section class="oe__section">
              <div class="oe__sec-head">
                <h3 class="oe__sec-title">{{ t(`${KEY}.sections.status`) }}</h3>
                <p class="oe__sec-hint">{{ t(`${KEY}.sections.statusHint`) }}</p>
              </div>

              <div class="field field--switch">
                <div class="field__switch-text">
                  <span class="field__label">{{ t(`${KEY}.fields.active`) }}</span>
                  <p class="field__hint">{{ t(`${KEY}.fields.activeHint.${editor.kind}`) }}</p>
                </div>
                <SettingsSwitch
                  :disabled="editor.readOnly"
                  :label="t(`${KEY}.fields.active`)"
                  :model-value="editor.draft.is_active"
                  @update:model-value="editor.setField('is_active', $event)"
                />
              </div>

              <p v-if="!editor.draft.is_active" class="oe__warn">
                <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                {{ t(`${KEY}.fields.inactiveWarning`) }}
              </p>
            </section>
          </div>

          <footer class="oe__foot">
            <transition name="foot" mode="out-in">
              <div
                v-if="editor.confirmingDiscard"
                key="discard"
                class="oe__foot-row oe__foot-row--warn"
              >
                <p class="oe__status">
                  <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                  {{ t(`${KEY}.discardText`) }}
                </p>
                <div class="oe__foot-actions">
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

              <div v-else key="main" class="oe__foot-row">
                <p class="oe__status" role="status" aria-live="polite">
                  <template v-if="editor.serverError">
                    <span class="oe__error">
                      <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>
                      {{ editor.serverError }}
                    </span>
                  </template>
                  <template v-else-if="editor.readOnly">
                    <i class="bi bi-eye" aria-hidden="true"></i>
                    {{ t(`${KEY}.viewOnlyHint`) }}
                  </template>
                  <template v-else-if="editor.movingFaculty">
                    <span class="oe__move">
                      <i class="bi bi-arrow-left-right" aria-hidden="true"></i>
                      {{ t(`${KEY}.movingNote`) }}
                    </span>
                  </template>
                  <template v-else-if="editor.dirty">
                    <span class="oe__dot" aria-hidden="true"></span>
                    {{ t(`${KEY}.unsaved`) }}
                  </template>
                  <template v-else-if="editor.mode === 'edit'">{{
                    t(`${KEY}.noChanges`)
                  }}</template>
                </p>

                <div class="oe__foot-actions">
                  <AppActionButton variant="quiet" @click="editor.requestClose()">
                    {{ editor.readOnly ? t(`${KEY}.close`) : t(`${KEY}.cancel`) }}
                  </AppActionButton>
                  <AppActionButton
                    v-if="!editor.readOnly"
                    :disabled="editor.mode === 'edit' && !editor.dirty"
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
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppActionButton from '@/components/common/AppActionButton.vue'
import AppSwatchPicker from '@/components/common/AppSwatchPicker.vue'
import {
  ORG_PALETTE,
  entityName,
  initialsOf,
  safeColor,
} from '@/features/organization/lib/orgStructure'
import OrgEmblem from '@/features/organization/ui/components/OrgEmblem.vue'
import OrgIconField from '@/features/organization/ui/components/OrgIconField.vue'
import SettingsInput from '@/features/user-settings/ui/components/SettingsInput.vue'
import SettingsSwitch from '@/features/user-settings/ui/components/SettingsSwitch.vue'

const PAGE = 'pages.organization'
const KEY = 'pages.organization.editor'

const props = defineProps({
  /** The reactive object returned by useOrgEditor. */
  editor: { type: Object, required: true },
  /** Faculties a department can belong to. */
  faculties: { type: Array, default: () => [] },
})

const { t, locale } = useI18n()
const uid = `oe-${Math.random().toString(36).slice(2, 8)}`
const titleId = `${uid}-title`

function facultyName(faculty) {
  return entityName(faculty, locale.value)
}

// A department takes the colour of the faculty it sits in.
const color = computed(() => {
  if (props.editor.isFaculty) return safeColor(props.editor.draft.color)
  const parent = props.faculties.find((faculty) => faculty.id === props.editor.draft.faculty_id)
  return safeColor(parent?.color)
})

const previewName = computed(() => {
  const draft = props.editor.draft
  const typed = String(locale.value === 'ar' ? draft.name_ar : draft.name_en).trim()
  const other = String(locale.value === 'ar' ? draft.name_en : draft.name_ar).trim()
  return typed || other || t(`${KEY}.untitled.${props.editor.kind}`)
})

const initials = computed(() => initialsOf(previewName.value))

const parentName = computed(() => {
  if (props.editor.isFaculty) return ''
  const parent = props.faculties.find((faculty) => faculty.id === props.editor.draft.faculty_id)
  return parent ? facultyName(parent) : ''
})

const saveLabel = computed(() => {
  if (props.editor.saving) return t(`${KEY}.saving`)
  return props.editor.mode === 'edit' ? t(`${KEY}.save`) : t(`${KEY}.create.${props.editor.kind}`)
})

/* ---- Focus: moves in on open, stays inside, returns on close ------------------- */

const panelEl = ref(null)
let returnFocus = null

watch(
  () => props.editor.open,
  (open) => {
    if (open) returnFocus = document.activeElement
  },
  { flush: 'sync' },
)

function focusFirst() {
  const panel = panelEl.value
  if (!panel) return
  const first = props.editor.readOnly
    ? panel.querySelector('.oe__close')
    : panel.querySelector('input:not(:disabled)')
  ;(first || panel).focus()
}

function restoreFocus() {
  if (returnFocus && typeof returnFocus.focus === 'function' && document.contains(returnFocus))
    returnFocus.focus()
  returnFocus = null
}

function trapTab(event) {
  const panel = panelEl.value
  if (!panel) return
  const focusable = [
    ...panel.querySelectorAll(
      'button:not(:disabled), input:not(:disabled), select:not(:disabled), textarea:not(:disabled), [tabindex="0"]',
    ),
  ].filter((node) => node.offsetParent !== null)
  if (!focusable.length) return
  const first = focusable[0]
  const last = focusable[focusable.length - 1]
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
.oe {
  position: fixed;
  inset: 0;
  z-index: 95;
  display: flex;
  justify-content: flex-end;
}

.oe__scrim {
  position: absolute;
  inset: 0;
  background: rgba(12, 14, 38, 0.36);
  backdrop-filter: blur(5px);
  -webkit-backdrop-filter: blur(5px);
}

.oe__panel {
  position: relative;
  display: flex;
  flex-direction: column;
  width: min(680px, 100vw);
  height: 100%;
  background: var(--ot-bg);
  box-shadow: var(--ot-shadow-xl);
  outline: none;
}

/* ---- Header --------------------------------------------------------------------- */

.oe__head {
  position: relative;
  flex-shrink: 0;
  padding: 22px 26px;
  background: var(--ot-surface);
  border-bottom: 1px solid var(--ot-border);
  overflow: hidden;
}

.oe__cover {
  position: absolute;
  inset: 0;
  background: radial-gradient(
    120% 130% at 0% 0%,
    color-mix(in srgb, var(--tone) 20%, transparent),
    transparent 58%
  );
  transition: background var(--ot-d-slow) var(--ot-ease);
  pointer-events: none;
}

.oe__orb {
  position: absolute;
  top: -130px;
  inset-inline-start: -50px;
  width: 230px;
  height: 230px;
  border-radius: 50%;
  background: color-mix(in srgb, var(--tone) 60%, #fff);
  filter: blur(38px);
  opacity: 0.5;
  animation: orb 15s var(--ot-ease) infinite alternate;
}

@keyframes orb {
  100% {
    transform: translate3d(80px, 26px, 0) scale(1.18);
  }
}

.oe__mesh {
  position: absolute;
  inset: 0;
  background-image: radial-gradient(
    color-mix(in srgb, var(--tone) 20%, transparent) 1px,
    transparent 1px
  );
  background-size: 16px 16px;
  -webkit-mask-image: linear-gradient(to bottom, rgba(0, 0, 0, 0.6), transparent 80%);
  mask-image: linear-gradient(to bottom, rgba(0, 0, 0, 0.6), transparent 80%);
}

.oe__head-row {
  position: relative;
  display: flex;
  align-items: center;
  gap: 18px;
}

.oe__titles {
  flex: 1;
  min-width: 0;
}

.oe__eyebrow {
  margin: 0;
  font-size: 0.68rem;
  font-weight: 800;
  letter-spacing: 0.14em;
  text-transform: uppercase;
  color: color-mix(in srgb, var(--tone) 80%, #000);
}

.oe__title {
  margin: 4px 0 0;
  font-size: clamp(1.2rem, 2.4vw, 1.55rem);
  font-weight: 800;
  letter-spacing: -0.03em;
  line-height: var(--ot-lh-tight);
  color: var(--ot-text);
  overflow-wrap: anywhere;
}

.oe__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-top: 9px;
}

.oe__code,
.oe__chip {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  height: 24px;
  padding: 0 9px;
  border-radius: var(--ot-r-pill);
  font-size: 0.7rem;
  font-weight: 700;
}

.oe__code {
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
}

.oe__chip {
  background: color-mix(in srgb, var(--ot-surface) 70%, transparent);
  border: 1px solid var(--ot-border);
  color: var(--ot-text-muted);
}

.oe__chip i {
  font-size: 10px;
}

.oe__chip--view {
  border-color: color-mix(in srgb, var(--ot-amber) 50%, transparent);
  color: #92400e;
}

.oe__close {
  align-self: flex-start;
  display: grid;
  place-items: center;
  flex-shrink: 0;
  width: 38px;
  height: 38px;
  border-radius: 12px;
  border: 1px solid var(--ot-border);
  background: var(--ot-surface);
  color: var(--ot-text-muted);
  cursor: pointer;
  transition:
    transform var(--ot-d-base) var(--ot-ease-spring),
    color var(--ot-d-fast) var(--ot-ease);
}

.oe__close:hover {
  color: var(--ot-text);
  transform: rotate(90deg);
}

.oe__close:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

/* ---- Body ------------------------------------------------------------------------ */

.oe__body {
  flex: 1;
  min-height: 0;
  overflow-y: auto;
  padding: 0 26px 32px;
  scrollbar-width: thin;
  scrollbar-color: var(--ot-border-strong) transparent;
}

.oe__section {
  padding-top: 22px;
}

.oe__section + .oe__section {
  margin-top: 22px;
  border-top: 1px solid var(--ot-border);
}

.oe__sec-head {
  margin-bottom: 16px;
}

.oe__sec-title {
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 800;
  letter-spacing: -0.02em;
  color: var(--ot-text);
}

.oe__sec-hint {
  margin: 4px 0 0;
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}

.oe__grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 18px 16px;
}

.field {
  display: grid;
  gap: 7px;
  align-content: start;
  min-width: 0;
}

.field--full {
  grid-column: 1 / -1;
}

.field__label {
  font-size: var(--ot-t-xs);
  font-weight: 800;
  color: var(--ot-text);
}

.field__hint,
.field__error,
.field__note {
  margin: 0;
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-snug);
}

.field__hint {
  color: var(--ot-text-faint);
}

.field__error {
  color: #be123c;
  font-weight: 700;
  animation: shake 360ms var(--ot-ease);
}

@keyframes shake {
  25% {
    transform: translateX(-3px);
  }
  75% {
    transform: translateX(3px);
  }
}

.field__note {
  display: flex;
  align-items: center;
  gap: 7px;
  color: var(--ot-brand-700);
  font-weight: 700;
}

.field--switch {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  padding: 14px 16px;
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
}

.field__switch-text {
  display: grid;
  gap: 3px;
}

/* Select, matched to the other fields. */
.select {
  position: relative;
  display: flex;
  align-items: center;
  height: 44px;
  border-radius: 12px;
  background: var(--ot-surface);
  border: 1px solid var(--ot-border-strong);
  box-shadow: var(--ot-shadow-xs);
  transition:
    border-color var(--ot-d-base) var(--ot-ease),
    box-shadow var(--ot-d-base) var(--ot-ease);
}

.select:focus-within {
  border-color: var(--ot-brand-500);
  box-shadow: 0 0 0 4px rgba(109, 94, 252, 0.12);
}

.select.is-invalid {
  border-color: var(--ot-danger);
}

.select__icon {
  width: 42px;
  text-align: center;
  color: var(--ot-text-faint);
  pointer-events: none;
}

.select__field {
  flex: 1;
  min-width: 0;
  height: 100%;
  padding-inline-end: 34px;
  border: none;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
  appearance: none;
  outline: none;
  cursor: pointer;
}

.select__chev {
  position: absolute;
  inset-inline-end: 14px;
  font-size: 11px;
  color: var(--ot-text-faint);
  pointer-events: none;
}

.oe__warn {
  display: flex;
  align-items: center;
  gap: 9px;
  margin: 12px 0 0;
  padding: 11px 14px;
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, var(--ot-amber) 13%, var(--ot-surface));
  color: #92400e;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  line-height: var(--ot-lh-snug);
}

/* ---- Footer ----------------------------------------------------------------------- */

.oe__foot {
  flex-shrink: 0;
  padding: 14px 26px;
  background: var(--ot-surface);
  border-top: 1px solid var(--ot-border);
}

.oe__foot-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  min-height: 42px;
}

.oe__status {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text-muted);
}

.oe__foot-row--warn .oe__status {
  color: #92400e;
}

.oe__foot-row--warn .oe__status i {
  color: var(--ot-amber);
}

.oe__error {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  color: #be123c;
}

.oe__move {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  color: var(--ot-brand-700);
}

.oe__dot {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: var(--ot-amber);
}

.oe__foot-actions {
  display: flex;
  flex-shrink: 0;
  gap: 8px;
}

.foot-enter-active,
.foot-leave-active {
  transition:
    opacity var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-out);
}

.foot-enter-from {
  opacity: 0;
  transform: translateY(8px);
}

.foot-leave-to {
  opacity: 0;
  transform: translateY(-6px);
}

/* ---- Motion: slides in from the reading end ---------------------------------------- */

.drawer-enter-active,
.drawer-leave-active {
  transition: opacity var(--ot-d-base) var(--ot-ease);
}

.drawer-enter-active .oe__panel {
  transition: transform var(--ot-d-slow) var(--ot-ease-out);
}

.drawer-leave-active .oe__panel {
  transition: transform var(--ot-d-base) var(--ot-ease);
}

.drawer-enter-from,
.drawer-leave-to {
  opacity: 0;
}

.drawer-enter-from .oe__panel,
.drawer-leave-to .oe__panel {
  transform: translateX(100%);
}

html[dir='rtl'] .drawer-enter-from .oe__panel,
html[dir='rtl'] .drawer-leave-to .oe__panel {
  transform: translateX(-100%);
}

@media (max-width: 640px) {
  .oe__head {
    padding: 18px;
  }

  .oe__body {
    padding-inline: 18px;
  }

  .oe__foot {
    padding: 12px 18px;
  }

  .oe__grid {
    grid-template-columns: minmax(0, 1fr);
  }

  .oe__foot-row {
    flex-direction: column;
    align-items: stretch;
  }

  .oe__foot-actions {
    justify-content: flex-end;
  }
}
</style>
