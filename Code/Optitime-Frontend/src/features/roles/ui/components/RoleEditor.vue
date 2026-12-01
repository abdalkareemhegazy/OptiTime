<template>
  <Teleport to="body">
    <transition name="drawer" @after-enter="focusFirst" @after-leave="restoreFocus">
      <div
        v-if="editor.open"
        class="re"
        @keydown.esc.stop="editor.requestClose()"
        @keydown.tab="trapTab"
      >
        <div class="re__scrim" aria-hidden="true" @click="editor.requestClose()"></div>

        <aside
          ref="panelEl"
          class="re__panel"
          role="dialog"
          aria-modal="true"
          :aria-labelledby="titleId"
          :style="{ '--role': color }"
          tabindex="-1"
        >
          <!-- Header: a live preview of the role -->
          <header class="re__head">
            <span class="re__cover" aria-hidden="true">
              <span class="re__orb re__orb--a"></span>
              <span class="re__orb re__orb--b"></span>
              <span class="re__mesh"></span>
            </span>

            <div class="re__head-row">
              <RoleEmblem :color="color" :icon="icon" :initials="initials" lifted size="lg" />
              <div class="re__titles">
                <p class="re__eyebrow">{{ t(`${KEY}.titles.${editor.mode}`) }}</p>
                <h2 :id="titleId" class="re__title">{{ previewName }}</h2>
                <div class="re__chips">
                  <code v-if="editor.draft.code" class="re__code" dir="ltr">{{
                    editor.draft.code
                  }}</code>
                  <span
                    v-if="editor.role?.is_system && editor.mode !== 'duplicate'"
                    class="re__chip"
                  >
                    <i class="bi bi-lock-fill" aria-hidden="true"></i>
                    {{ t('pages.rolesManagement.card.system') }}
                  </span>
                  <span v-if="editor.mode === 'duplicate' && basedOn" class="re__chip">
                    <i class="bi bi-copy" aria-hidden="true"></i>
                    {{ t(`${KEY}.basedOn`, { role: basedOn }) }}
                  </span>
                  <span v-else-if="editor.role" class="re__chip">
                    <i class="bi bi-people-fill" aria-hidden="true"></i>
                    {{
                      t('pages.rolesManagement.card.members', { count: editor.role.users_count })
                    }}
                  </span>
                  <span v-if="editor.readOnly" class="re__chip re__chip--view">
                    <i class="bi bi-eye" aria-hidden="true"></i>
                    {{ t(`${KEY}.viewOnly`) }}
                  </span>
                </div>
              </div>
              <button
                type="button"
                class="re__close"
                :aria-label="t(`${KEY}.close`)"
                @click="editor.requestClose()"
              >
                <i class="bi bi-x-lg" aria-hidden="true"></i>
              </button>
            </div>

            <!-- Jumps between the two sections; follows the scroll position. -->
            <nav class="re__tabs" :aria-label="t(`${KEY}.sectionsLabel`)">
              <span class="re__tab-ink" :class="`is-${activeSection}`" aria-hidden="true"></span>
              <button
                type="button"
                class="re__tab"
                :class="{ 'is-active': activeSection === 'identity' }"
                @click="scrollToSection('identity')"
              >
                <i class="bi bi-person-vcard" aria-hidden="true"></i>
                {{ t(`${KEY}.sections.identity`) }}
              </button>
              <button
                type="button"
                class="re__tab"
                :class="{ 'is-active': activeSection === 'permissions' }"
                @click="scrollToSection('permissions')"
              >
                <i class="bi bi-key" aria-hidden="true"></i>
                {{ t(`${KEY}.sections.permissions`) }}
                <span class="re__tab-count">{{ editor.draft.permissions.length }}</span>
              </button>
            </nav>
          </header>

          <div ref="bodyEl" class="re__body" @scroll.passive="onScroll">
            <!-- Identity -->
            <section ref="identityEl" class="re__section">
              <div class="re__sec-head">
                <h3 class="re__sec-title">{{ t(`${KEY}.sections.identity`) }}</h3>
                <p class="re__sec-hint">{{ t(`${KEY}.identityHint`) }}</p>
              </div>

              <div class="re__grid">
                <div class="field">
                  <label class="field__label" :for="`${uid}-name-ar`">{{
                    t(`${KEY}.fields.nameAr`)
                  }}</label>
                  <SettingsInput
                    :input-id="`${uid}-name-ar`"
                    :model-value="editor.draft.name_ar"
                    icon="bi bi-translate"
                    :placeholder="t(`${KEY}.fields.nameArPlaceholder`)"
                    :disabled="editor.readOnly"
                    :invalid="Boolean(editor.errors.name_ar)"
                    dir="rtl"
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
                    :input-id="`${uid}-name-en`"
                    :model-value="editor.draft.name_en"
                    icon="bi bi-fonts"
                    :placeholder="t(`${KEY}.fields.nameEnPlaceholder`)"
                    :disabled="editor.readOnly"
                    :invalid="Boolean(editor.errors.name_en)"
                    dir="ltr"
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
                    :input-id="`${uid}-code`"
                    :model-value="editor.draft.code"
                    :icon="editor.codeLocked ? 'bi bi-lock' : 'bi bi-hash'"
                    placeholder="lab_supervisor"
                    :disabled="editor.readOnly || editor.codeLocked"
                    :invalid="Boolean(editor.errors.code)"
                    dir="ltr"
                    @update:model-value="editor.setField('code', $event)"
                  />
                  <p v-if="editor.errors.code" class="field__error">{{ editor.errors.code }}</p>
                  <p v-else class="field__hint">
                    {{
                      editor.codeLocked
                        ? t(`${KEY}.fields.codeLocked`)
                        : t(`${KEY}.fields.codeHint`)
                    }}
                  </p>
                </div>

                <div class="field field--full">
                  <span class="field__label">{{ t(`${KEY}.fields.color`) }}</span>
                  <AppSwatchPicker
                    :palette="ROLE_PALETTE"
                    :custom-label="t(`${KEY}.fields.colorCustom`)"
                    :disabled="editor.readOnly"
                    :label="t(`${KEY}.fields.color`)"
                    :model-value="editor.draft.sidebar_color"
                    @update:model-value="editor.setField('sidebar_color', $event)"
                  />
                  <p class="field__hint">{{ t(`${KEY}.fields.colorHint`) }}</p>
                </div>

                <div class="field field--full">
                  <label class="field__label" :for="`${uid}-description`">{{
                    t(`${KEY}.fields.description`)
                  }}</label>
                  <div class="ta" :class="{ 'is-disabled': editor.readOnly }">
                    <textarea
                      :id="`${uid}-description`"
                      class="ta__field"
                      rows="3"
                      maxlength="500"
                      :value="editor.draft.description"
                      :placeholder="t(`${KEY}.fields.descriptionPlaceholder`)"
                      :disabled="editor.readOnly"
                      @input="editor.setField('description', $event.target.value)"
                    ></textarea>
                    <span class="ta__count">{{ editor.draft.description.length }}/500</span>
                  </div>
                </div>

                <div class="field field--full field--switch">
                  <div class="field__switch-text">
                    <span class="field__label">{{ t(`${KEY}.fields.active`) }}</span>
                    <p class="field__hint">
                      {{
                        editor.activeLocked
                          ? t(`${KEY}.fields.activeLocked`)
                          : t(`${KEY}.fields.activeHint`)
                      }}
                    </p>
                  </div>
                  <SettingsSwitch
                    :disabled="editor.readOnly || editor.activeLocked"
                    :label="t(`${KEY}.fields.active`)"
                    :model-value="editor.draft.is_active"
                    @update:model-value="editor.setField('is_active', $event)"
                  />
                </div>

                <div class="field field--full">
                  <span class="field__label">{{ t(`${KEY}.fields.scopeLevel`) }}</span>
                  <div class="reach" role="radiogroup" :aria-label="t(`${KEY}.fields.scopeLevel`)">
                    <button
                      v-for="level in SCOPE_LEVELS"
                      :key="level.value"
                      type="button"
                      role="radio"
                      class="reach__opt"
                      :class="{ 'is-on': editor.draft.scope_level === level.value }"
                      :aria-checked="editor.draft.scope_level === level.value"
                      :disabled="editor.readOnly || editor.codeLocked"
                      @click="editor.setField('scope_level', level.value)"
                    >
                      <i :class="level.icon" aria-hidden="true"></i>
                      <span>{{ t(`${KEY}.scopeLevels.${level.value}`) }}</span>
                    </button>
                  </div>
                  <p class="field__hint">
                    {{
                      editor.codeLocked
                        ? t(`${KEY}.fields.scopeLevelLocked`)
                        : t(`${KEY}.scopeHints.${editor.draft.scope_level}`)
                    }}
                  </p>
                </div>

                <div class="field field--full field--switch">
                  <div class="field__switch-text">
                    <span class="field__label">{{ t(`${KEY}.fields.requiresTwoFactor`) }}</span>
                    <p class="field__hint">{{ t(`${KEY}.fields.requiresTwoFactorHint`) }}</p>
                  </div>
                  <SettingsSwitch
                    :disabled="editor.readOnly"
                    :label="t(`${KEY}.fields.requiresTwoFactor`)"
                    :model-value="editor.draft.requires_two_factor"
                    @update:model-value="editor.setField('requires_two_factor', $event)"
                  />
                </div>
              </div>
            </section>

            <!-- Permissions -->
            <section ref="permissionsEl" class="re__section">
              <div class="re__sec-head">
                <h3 class="re__sec-title">{{ t(`${KEY}.sections.permissions`) }}</h3>
                <p class="re__sec-hint">{{ t(`${KEY}.permissionsHint`) }}</p>
              </div>
              <PermissionEditor
                :catalog="catalog"
                :color="color"
                :locked="editor.lockedCodes"
                :model-value="editor.draft.permissions"
                :presets="presetsForEditor"
                :read-only="editor.readOnly"
                @update:model-value="editor.setPermissions($event)"
              />
            </section>
          </div>

          <footer class="re__foot">
            <transition name="foot" mode="out-in">
              <div
                v-if="editor.confirmingDiscard"
                key="discard"
                class="re__foot-row re__foot-row--warn"
              >
                <p class="re__status">
                  <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                  {{ t(`${KEY}.discardText`) }}
                </p>
                <div class="re__foot-actions">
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

              <div v-else key="main" class="re__foot-row">
                <p class="re__status" role="status" aria-live="polite">
                  <template v-if="editor.serverError">
                    <span class="re__error">
                      <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>
                      {{ editor.serverError }}
                    </span>
                  </template>
                  <template v-else-if="editor.readOnly">
                    <i class="bi bi-eye" aria-hidden="true"></i>
                    {{ t(`${KEY}.viewOnlyHint`) }}
                  </template>
                  <template v-else-if="editor.mode === 'edit'">
                    <template v-if="editor.diff.added || editor.diff.removed">
                      <span v-if="editor.diff.added" class="re__delta re__delta--add">
                        <i class="bi bi-plus-circle-fill" aria-hidden="true"></i>
                        {{ t(`${KEY}.diff.added`, { count: editor.diff.added }) }}
                      </span>
                      <span v-if="editor.diff.removed" class="re__delta re__delta--remove">
                        <i class="bi bi-dash-circle-fill" aria-hidden="true"></i>
                        {{ t(`${KEY}.diff.removed`, { count: editor.diff.removed }) }}
                      </span>
                    </template>
                    <template v-else-if="editor.dirty">
                      <span class="re__dot" aria-hidden="true"></span>
                      {{ t(`${KEY}.diff.detailsChanged`) }}
                    </template>
                    <template v-else>{{ t(`${KEY}.diff.none`) }}</template>
                  </template>
                  <template v-else>
                    <i class="bi bi-key" aria-hidden="true"></i>
                    {{ t(`${KEY}.diff.selected`, { count: editor.draft.permissions.length }) }}
                  </template>
                </p>

                <div class="re__foot-actions">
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
  ROLE_PALETTE,
  roleIcon,
  roleInitials,
  roleName,
  safeColor,
} from '@/features/roles/lib/roleIdentity'
import PermissionEditor from '@/features/roles/ui/components/PermissionEditor.vue'
import RoleEmblem from '@/features/roles/ui/components/RoleEmblem.vue'
import SettingsInput from '@/features/user-settings/ui/components/SettingsInput.vue'
import SettingsSwitch from '@/features/user-settings/ui/components/SettingsSwitch.vue'

/** How far a role is meant to reach: the whole university down to one person. */
const SCOPE_LEVELS = [
  { value: 'global', icon: 'bi bi-globe2' },
  { value: 'faculty', icon: 'bi bi-bank' },
  { value: 'department', icon: 'bi bi-diagram-3' },
  { value: 'self', icon: 'bi bi-person' },
]

const KEY = 'pages.rolesManagement.editor'

const props = defineProps({
  /** The reactive object returned by useRoleEditor. */
  editor: { type: Object, required: true },
  catalog: { type: Object, required: true },
  /** Role views that can seed the permission list ("start from"). */
  presets: { type: Array, default: () => [] },
})

const { t, te, locale } = useI18n()
const uid = `re-${Math.random().toString(36).slice(2, 8)}`
const titleId = `${uid}-title`

const color = computed(() => safeColor(props.editor.draft.sidebar_color))

const previewName = computed(() => {
  const draft = props.editor.draft
  const typed = (locale.value === 'ar' ? draft.name_ar : draft.name_en).trim()
  if (typed && typed.toLowerCase() !== draft.code) return typed
  if (props.editor.role && props.editor.mode !== 'duplicate') {
    return roleName({ ...props.editor.role, ...draft }, { t, te, locale: locale.value })
  }
  return (
    typed || (locale.value === 'ar' ? draft.name_en : draft.name_ar).trim() || t(`${KEY}.untitled`)
  )
})

// System roles keep their icon; everything else shows its initials.
const icon = computed(() =>
  props.editor.role?.is_system && props.editor.mode !== 'duplicate'
    ? roleIcon(props.editor.role.code)
    : '',
)
const initials = computed(() => roleInitials(previewName.value))

const basedOn = computed(() =>
  props.editor.mode === 'duplicate' && props.editor.role
    ? roleName(props.editor.role, { t, te, locale: locale.value })
    : '',
)

const presetsForEditor = computed(() =>
  props.presets
    .filter((view) => view.id !== props.editor.role?.id || props.editor.mode === 'duplicate')
    .map((view) => ({ id: view.id, name: view.name, permissions: view.role.permissions })),
)

const saveLabel = computed(() => {
  if (props.editor.saving) return t(`${KEY}.saving`)
  return props.editor.mode === 'edit' ? t(`${KEY}.save`) : t(`${KEY}.create`)
})

/* ---- Sections and scroll-spy ----------------------------------------------------- */

const bodyEl = ref(null)
const identityEl = ref(null)
const permissionsEl = ref(null)
const activeSection = ref('identity')

function onScroll() {
  const body = bodyEl.value
  const target = permissionsEl.value
  if (!body || !target) return
  activeSection.value =
    target.offsetTop - body.scrollTop <= body.clientHeight * 0.35 ? 'permissions' : 'identity'
}

function scrollToSection(name) {
  const target = name === 'permissions' ? permissionsEl.value : identityEl.value
  bodyEl.value?.scrollTo({
    top: name === 'identity' ? 0 : target.offsetTop - 8,
    behavior: 'smooth',
  })
}

watch(
  () => props.editor.open,
  (open) => {
    if (open) activeSection.value = 'identity'
  },
)

/* ---- Focus: moves in on open, stays inside, returns on close ------------------------- */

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
    ? panel.querySelector('.re__close')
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
      'button:not(:disabled), input:not(:disabled), textarea:not(:disabled), select:not(:disabled), [tabindex="0"]',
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
.re {
  position: fixed;
  inset: 0;
  z-index: 95;
  display: flex;
  justify-content: flex-end;
}

.re__scrim {
  position: absolute;
  inset: 0;
  background: rgba(12, 14, 38, 0.36);
  backdrop-filter: blur(5px);
  -webkit-backdrop-filter: blur(5px);
}

.re__panel {
  position: relative;
  display: flex;
  flex-direction: column;
  width: min(780px, 100vw);
  height: 100%;
  background: var(--ot-bg);
  box-shadow: var(--ot-shadow-xl);
  outline: none;
}

/* ---- Header ------------------------------------------------------------------------ */

.re__head {
  position: relative;
  flex-shrink: 0;
  padding: 22px 26px 0;
  background: var(--ot-surface);
  border-bottom: 1px solid var(--ot-border);
  overflow: hidden;
}

.re__cover {
  position: absolute;
  inset: 0;
  background:
    radial-gradient(
      120% 120% at 0% 0%,
      color-mix(in srgb, var(--role) 22%, transparent),
      transparent 55%
    ),
    radial-gradient(
      90% 120% at 100% 0%,
      color-mix(in srgb, var(--role) 12%, transparent),
      transparent 60%
    );
  transition: background var(--ot-d-slow) var(--ot-ease);
  pointer-events: none;
}

.re__orb {
  position: absolute;
  border-radius: 50%;
  filter: blur(36px);
  opacity: 0.55;
}

.re__orb--a {
  width: 220px;
  height: 220px;
  top: -120px;
  inset-inline-start: -40px;
  background: color-mix(in srgb, var(--role) 70%, #fff);
  animation: orb 14s var(--ot-ease) infinite alternate;
}

.re__orb--b {
  width: 180px;
  height: 180px;
  top: -110px;
  inset-inline-end: 12%;
  background: color-mix(in srgb, var(--role) 40%, var(--ot-cyan));
  animation: orb 17s var(--ot-ease) infinite alternate-reverse;
}

@keyframes orb {
  100% {
    transform: translate3d(90px, 30px, 0) scale(1.2);
  }
}

.re__mesh {
  position: absolute;
  inset: 0;
  background-image: radial-gradient(
    color-mix(in srgb, var(--role) 22%, transparent) 1px,
    transparent 1px
  );
  background-size: 16px 16px;
  -webkit-mask-image: linear-gradient(to bottom, rgba(0, 0, 0, 0.7), transparent 85%);
  mask-image: linear-gradient(to bottom, rgba(0, 0, 0, 0.7), transparent 85%);
}

.re__head-row {
  position: relative;
  display: flex;
  align-items: center;
  gap: 18px;
}

.re__titles {
  flex: 1;
  min-width: 0;
}

.re__eyebrow {
  margin: 0;
  font-size: 0.68rem;
  font-weight: 800;
  letter-spacing: 0.14em;
  text-transform: uppercase;
  color: color-mix(in srgb, var(--role) 80%, #000);
}

.re__title {
  margin: 4px 0 0;
  font-size: clamp(1.25rem, 2.4vw, 1.6rem);
  font-weight: 800;
  letter-spacing: -0.03em;
  line-height: var(--ot-lh-tight);
  color: var(--ot-text);
  overflow-wrap: anywhere;
}

.re__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-top: 9px;
}

.re__code,
.re__chip {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  height: 24px;
  padding: 0 9px;
  border-radius: var(--ot-r-pill);
  font-size: 0.7rem;
  font-weight: 700;
}

.re__code {
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
}

.re__chip {
  background: color-mix(in srgb, var(--ot-surface) 70%, transparent);
  border: 1px solid var(--ot-border);
  color: var(--ot-text-muted);
}

.re__chip i {
  font-size: 10px;
}

.re__chip--view {
  border-color: color-mix(in srgb, var(--ot-amber) 50%, transparent);
  color: #92400e;
}

.re__close {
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
    color var(--ot-d-fast) var(--ot-ease),
    border-color var(--ot-d-fast) var(--ot-ease);
}

.re__close:hover {
  color: var(--ot-text);
  border-color: var(--ot-border-strong);
  transform: rotate(90deg);
}

.re__close:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

/* ---- Section tabs ------------------------------------------------------------------- */

.re__tabs {
  position: relative;
  display: grid;
  grid-template-columns: 1fr 1fr;
  margin-top: 18px;
}

.re__tab {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  height: 46px;
  border: none;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text-muted);
  cursor: pointer;
  transition: color var(--ot-d-base) var(--ot-ease);
}

.re__tab.is-active {
  color: var(--ot-text);
}

.re__tab:focus-visible {
  outline: none;
  box-shadow: inset var(--ot-ring);
}

.re__tab-count {
  min-width: 24px;
  height: 20px;
  padding: 0 7px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--role) 14%, transparent);
  color: color-mix(in srgb, var(--role) 85%, #000);
  font-size: 0.68rem;
  font-weight: 800;
  line-height: 20px;
  font-variant-numeric: tabular-nums;
}

/* Physical left: a grid half is the same offset in both directions. */
.re__tab-ink {
  position: absolute;
  bottom: 0;
  left: 0;
  width: 50%;
  height: 3px;
  border-radius: 3px 3px 0 0;
  background: var(--role);
  transition: transform var(--ot-d-slow) var(--ot-ease-spring);
}

.re__tab-ink.is-permissions {
  transform: translateX(100%);
}

html[dir='rtl'] .re__tab-ink {
  left: auto;
  right: 0;
}

html[dir='rtl'] .re__tab-ink.is-permissions {
  transform: translateX(-100%);
}

/* ---- Body --------------------------------------------------------------------------- */

.re__body {
  flex: 1;
  min-height: 0;
  overflow-y: auto;
  padding: 8px 26px 32px;
  scrollbar-width: thin;
  scrollbar-color: var(--ot-border-strong) transparent;
}

.re__section {
  padding-top: 22px;
}

.re__section + .re__section {
  margin-top: 26px;
  border-top: 1px solid var(--ot-border);
}

.re__sec-head {
  margin-bottom: 16px;
}

.re__sec-title {
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 800;
  letter-spacing: -0.02em;
  color: var(--ot-text);
}

.re__sec-hint {
  margin: 4px 0 0;
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}

.re__grid {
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
.field__error {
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

.reach {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 8px;
}

.reach__opt {
  display: grid;
  justify-items: center;
  gap: 4px;
  padding: 10px 6px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  color: var(--ot-text-muted);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  cursor: pointer;
  transition:
    border-color var(--ot-d-base) var(--ot-ease),
    background var(--ot-d-base) var(--ot-ease),
    color var(--ot-d-base) var(--ot-ease);
}

.reach__opt i {
  font-size: 16px;
}

.reach__opt.is-on {
  border-color: color-mix(in srgb, var(--ot-brand-500) 50%, transparent);
  background: color-mix(in srgb, var(--ot-brand-500) 9%, var(--ot-surface));
  color: var(--ot-brand-600, var(--ot-brand-500));
}

.reach__opt:disabled {
  cursor: not-allowed;
  opacity: 0.75;
}

@media (max-width: 520px) {
  .reach {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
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

/* Description: styled like the other inputs. */
.ta {
  position: relative;
  border-radius: 12px;
  background: var(--ot-surface);
  border: 1px solid var(--ot-border-strong);
  box-shadow: var(--ot-shadow-xs);
  transition:
    border-color var(--ot-d-base) var(--ot-ease),
    box-shadow var(--ot-d-base) var(--ot-ease);
}

.ta:focus-within {
  border-color: var(--ot-brand-500);
  box-shadow: 0 0 0 4px rgba(109, 94, 252, 0.12);
}

.ta.is-disabled {
  background: var(--ot-surface-2);
  opacity: 0.7;
}

.ta__field {
  display: block;
  width: 100%;
  min-height: 88px;
  padding: 12px 14px 26px;
  border: none;
  border-radius: inherit;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 500;
  line-height: var(--ot-lh-base);
  color: var(--ot-text);
  resize: vertical;
  outline: none;
}

.ta__field::placeholder {
  color: var(--ot-text-faint);
}

.ta__count {
  position: absolute;
  bottom: 8px;
  inset-inline-end: 12px;
  font-size: 0.66rem;
  font-weight: 700;
  color: var(--ot-text-faint);
  font-variant-numeric: tabular-nums;
}

/* ---- Footer --------------------------------------------------------------------------- */

.re__foot {
  flex-shrink: 0;
  padding: 14px 26px;
  background: var(--ot-surface);
  border-top: 1px solid var(--ot-border);
}

.re__foot-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  min-height: 42px;
}

.re__status {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 12px;
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text-muted);
}

.re__foot-row--warn .re__status {
  color: #92400e;
}

.re__foot-row--warn .re__status i {
  color: var(--ot-amber);
}

.re__error {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  color: #be123c;
}

.re__delta {
  display: inline-flex;
  align-items: center;
  gap: 6px;
}

.re__delta--add {
  color: #047857;
}

.re__delta--remove {
  color: #be123c;
}

.re__dot {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: var(--ot-amber);
}

.re__foot-actions {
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

/* ---- Drawer motion: slides in from the reading end ------------------------------------ */

.drawer-enter-active,
.drawer-leave-active {
  transition: opacity var(--ot-d-base) var(--ot-ease);
}

.drawer-enter-active .re__panel {
  transition: transform var(--ot-d-slow) var(--ot-ease-out);
}

.drawer-leave-active .re__panel {
  transition: transform var(--ot-d-base) var(--ot-ease);
}

.drawer-enter-from,
.drawer-leave-to {
  opacity: 0;
}

.drawer-enter-from .re__panel,
.drawer-leave-to .re__panel {
  transform: translateX(100%);
}

html[dir='rtl'] .drawer-enter-from .re__panel,
html[dir='rtl'] .drawer-leave-to .re__panel {
  transform: translateX(-100%);
}

@media (max-width: 640px) {
  .re__head {
    padding: 18px 18px 0;
  }

  .re__body {
    padding-inline: 18px;
  }

  .re__foot {
    padding: 12px 18px;
  }

  .re__grid {
    grid-template-columns: minmax(0, 1fr);
  }

  .re__foot-row {
    flex-direction: column;
    align-items: stretch;
  }

  .re__foot-actions {
    justify-content: flex-end;
  }
}
</style>
