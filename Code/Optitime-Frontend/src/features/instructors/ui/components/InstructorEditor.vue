<template>
  <Teleport to="body">
    <transition name="drawer" @after-enter="focusFirst" @after-leave="restoreFocus">
      <div
        v-if="editor.open"
        class="ie"
        @keydown.esc.stop="editor.requestClose()"
        @keydown.tab="trapTab"
      >
        <div class="ie__scrim" aria-hidden="true" @click="editor.requestClose()"></div>

        <aside
          ref="panelEl"
          class="ie__panel"
          role="dialog"
          aria-modal="true"
          :aria-labelledby="titleId"
          tabindex="-1"
        >
          <header class="ie__head">
            <span class="ie__cover" aria-hidden="true">
              <span class="ie__orb"></span>
              <span class="ie__mesh"></span>
            </span>

            <div class="ie__head-row">
              <UserAvatar
                :active="editor.draft.is_active"
                :avatar="editor.view?.avatar"
                color="#059669"
                :initials="initials"
                size="lg"
              />
              <div class="ie__titles">
                <p class="ie__eyebrow">{{ t(`${KEY}.titles.${editor.mode}`) }}</p>
                <h2 :id="titleId" class="ie__title">{{ previewName }}</h2>
                <div class="ie__chips">
                  <span v-if="editor.draft.email" class="ie__chip" dir="ltr">{{
                    editor.draft.email
                  }}</span>
                  <span v-if="editor.view" class="ie__chip">
                    <i class="bi bi-easel" aria-hidden="true"></i>
                    {{ t(`${PAGE}.row.sections`, { count: editor.view.plannedSections }) }}
                  </span>
                  <span v-if="editor.readOnly" class="ie__chip ie__chip--view">
                    <i class="bi bi-eye" aria-hidden="true"></i>
                    {{ t(`${KEY}.viewOnly`) }}
                  </span>
                </div>
              </div>
              <button
                type="button"
                class="ie__close"
                :aria-label="t(`${KEY}.close`)"
                @click="editor.requestClose()"
              >
                <i class="bi bi-x-lg" aria-hidden="true"></i>
              </button>
            </div>
          </header>

          <div class="ie__body">
            <!-- What they already teach: the reason the hours below matter -->
            <section v-if="editor.view" class="ie__section ie__section--first">
              <div class="ie__sec-head">
                <h3 class="ie__sec-title">{{ t(`${KEY}.sections.load`) }}</h3>
                <p class="ie__sec-hint">{{ t(`${KEY}.sections.loadHint`) }}</p>
              </div>

              <div class="ie__load">
                <LoadBar
                  :max-hours="Number(editor.draft.max_work_hours_per_week) || 0"
                  :min-hours="Number(editor.draft.min_work_hours_per_week) || 0"
                  :over-by="editor.view.overBy"
                  :planned-hours="editor.view.plannedHours"
                  :ratio="editor.view.loadRatio"
                  :state="editor.view.loadState"
                />
                <dl class="ie__facts">
                  <div>
                    <dt>{{ t(`${KEY}.facts.sections`) }}</dt>
                    <dd>{{ editor.view.plannedSections }}</dd>
                  </div>
                  <div>
                    <dt>{{ t(`${KEY}.facts.held`) }}</dt>
                    <dd>{{ editor.view.sections }}</dd>
                  </div>
                  <div>
                    <dt>{{ t(`${KEY}.facts.grid`) }}</dt>
                    <dd>
                      {{
                        editor.view.hasAvailability
                          ? t(`${PAGE}.row.blocked`, { count: editor.view.blockedHours })
                          : t(`${PAGE}.row.noGrid`)
                      }}
                    </dd>
                  </div>
                </dl>
              </div>
            </section>

            <!-- Identity -->
            <section class="ie__section" :class="{ 'ie__section--first': !editor.view }">
              <div class="ie__sec-head">
                <h3 class="ie__sec-title">{{ t(`${KEY}.sections.identity`) }}</h3>
                <p class="ie__sec-hint">{{ t(`${KEY}.sections.identityHint`) }}</p>
              </div>

              <div class="ie__grid">
                <div class="field field--full">
                  <label class="field__label" :for="`${uid}-name`">{{
                    t(`${KEY}.fields.name`)
                  }}</label>
                  <SettingsInput
                    :disabled="editor.readOnly"
                    icon="bi bi-person-video3"
                    :input-id="`${uid}-name`"
                    :invalid="Boolean(editor.errors.name)"
                    :model-value="editor.draft.name"
                    :placeholder="t(`${KEY}.fields.namePlaceholder`)"
                    @update:model-value="editor.setField('name', $event)"
                  />
                  <p v-if="editor.errors.name" class="field__error">{{ editor.errors.name }}</p>
                </div>

                <div class="field field--full">
                  <label class="field__label" :for="`${uid}-email`">{{
                    t(`${KEY}.fields.email`)
                  }}</label>
                  <SettingsInput
                    :disabled="editor.readOnly"
                    icon="bi bi-envelope"
                    :input-id="`${uid}-email`"
                    :invalid="Boolean(editor.errors.email)"
                    :model-value="editor.draft.email"
                    placeholder="name@optitime.local"
                    type="email"
                    @update:model-value="editor.setField('email', $event)"
                  />
                  <p v-if="editor.errors.email" class="field__error">{{ editor.errors.email }}</p>
                  <p v-else class="field__hint">{{ t(`${KEY}.fields.emailHint`) }}</p>
                </div>
              </div>
            </section>

            <!-- Teaching profile -->
            <section class="ie__section">
              <div class="ie__sec-head">
                <h3 class="ie__sec-title">{{ t(`${KEY}.sections.teaching`) }}</h3>
                <p class="ie__sec-hint">{{ t(`${KEY}.sections.teachingHint`) }}</p>
              </div>

              <div class="ie__grid">
                <div class="field field--full">
                  <label class="field__label" :for="`${uid}-specialization`">
                    {{ t(`${KEY}.fields.specialization`) }}
                  </label>
                  <div class="ie__with-action">
                    <div
                      class="select"
                      :class="{ 'is-invalid': Boolean(editor.errors.specialization_id) }"
                    >
                      <i class="bi bi-bookmark-star select__icon" aria-hidden="true"></i>
                      <select
                        :id="`${uid}-specialization`"
                        class="select__field"
                        :disabled="editor.readOnly"
                        :value="editor.draft.specialization_id"
                        @change="editor.setField('specialization_id', $event.target.value)"
                      >
                        <option v-if="!editor.draft.specialization_id" value="">
                          {{ t(`${KEY}.fields.specializationPlaceholder`) }}
                        </option>
                        <option
                          v-for="option in editor.specializationOptions"
                          :key="option.id"
                          :value="option.id"
                        >
                          {{ nameOf(option) }}
                        </option>
                      </select>
                      <i class="bi bi-chevron-down select__chev" aria-hidden="true"></i>
                    </div>
                    <button
                      v-if="canCreateSpecialization && !editor.readOnly"
                      type="button"
                      class="ie__add"
                      :title="t(`${KEY}.fields.newSpecialization`)"
                      @click="$emit('create-specialization')"
                    >
                      <i class="bi bi-plus-lg" aria-hidden="true"></i>
                      <span>{{ t(`${KEY}.fields.newSpecialization`) }}</span>
                    </button>
                  </div>
                  <p v-if="editor.errors.specialization_id" class="field__error">
                    {{ editor.errors.specialization_id }}
                  </p>
                  <p v-else class="field__hint">{{ t(`${KEY}.fields.specializationHint`) }}</p>
                </div>

                <div class="field">
                  <label class="field__label" :for="`${uid}-min`">{{
                    t(`${KEY}.fields.minHours`)
                  }}</label>
                  <SettingsInput
                    :disabled="editor.readOnly"
                    icon="bi bi-arrow-down-short"
                    :input-id="`${uid}-min`"
                    :invalid="Boolean(editor.errors.min_work_hours_per_week)"
                    :model-value="String(editor.draft.min_work_hours_per_week ?? '')"
                    type="number"
                    @update:model-value="editor.setField('min_work_hours_per_week', $event)"
                  />
                  <p v-if="editor.errors.min_work_hours_per_week" class="field__error">
                    {{ editor.errors.min_work_hours_per_week }}
                  </p>
                  <p v-else class="field__hint">{{ t(`${KEY}.fields.minHoursHint`) }}</p>
                </div>

                <div class="field">
                  <label class="field__label" :for="`${uid}-max`">{{
                    t(`${KEY}.fields.maxHours`)
                  }}</label>
                  <SettingsInput
                    :disabled="editor.readOnly"
                    icon="bi bi-arrow-up-short"
                    :input-id="`${uid}-max`"
                    :invalid="Boolean(editor.errors.max_work_hours_per_week)"
                    :model-value="String(editor.draft.max_work_hours_per_week ?? '')"
                    type="number"
                    @update:model-value="editor.setField('max_work_hours_per_week', $event)"
                  />
                  <p v-if="editor.errors.max_work_hours_per_week" class="field__error">
                    {{ editor.errors.max_work_hours_per_week }}
                  </p>
                  <p v-else class="field__hint">{{ t(`${KEY}.fields.maxHoursHint`) }}</p>
                </div>

                <div class="field">
                  <label class="field__label" :for="`${uid}-faculty`">{{
                    t(`${KEY}.fields.faculty`)
                  }}</label>
                  <div class="select">
                    <i class="bi bi-bank select__icon" aria-hidden="true"></i>
                    <select
                      :id="`${uid}-faculty`"
                      class="select__field"
                      :disabled="editor.readOnly"
                      :value="editor.draft.faculty_id"
                      @change="editor.setField('faculty_id', $event.target.value)"
                    >
                      <option value="">{{ t(`${KEY}.fields.none`) }}</option>
                      <option v-for="faculty in faculties" :key="faculty.id" :value="faculty.id">
                        {{ entityName(faculty, locale) }}
                      </option>
                    </select>
                    <i class="bi bi-chevron-down select__chev" aria-hidden="true"></i>
                  </div>
                </div>

                <div class="field">
                  <label class="field__label" :for="`${uid}-department`">{{
                    t(`${KEY}.fields.department`)
                  }}</label>
                  <div class="select">
                    <i class="bi bi-diagram-3 select__icon" aria-hidden="true"></i>
                    <select
                      :id="`${uid}-department`"
                      class="select__field"
                      :disabled="editor.readOnly"
                      :value="editor.draft.department_id"
                      @change="editor.setField('department_id', $event.target.value)"
                    >
                      <option value="">{{ t(`${KEY}.fields.none`) }}</option>
                      <option
                        v-for="option in editor.departmentOptions"
                        :key="option.id"
                        :value="option.id"
                      >
                        {{ departmentLabel(option) }}
                      </option>
                    </select>
                    <i class="bi bi-chevron-down select__chev" aria-hidden="true"></i>
                  </div>
                </div>
              </div>

              <p v-if="editor.belowCurrentLoad" class="ie__warn">
                <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                {{ t(`${KEY}.fields.belowLoad`, { count: editor.belowCurrentLoad }) }}
              </p>
            </section>

            <!-- Password -->
            <section class="ie__section">
              <div class="ie__sec-head">
                <h3 class="ie__sec-title">{{ t(`${KEY}.sections.password`) }}</h3>
                <p class="ie__sec-hint">
                  {{
                    editor.mode === 'create'
                      ? t(`${KEY}.sections.passwordHintNew`)
                      : t(`${KEY}.sections.passwordHintEdit`)
                  }}
                </p>
              </div>

              <div class="field">
                <label class="field__label" :for="`${uid}-password`">
                  {{
                    editor.mode === 'create'
                      ? t(`${KEY}.fields.password`)
                      : t(`${KEY}.fields.newPassword`)
                  }}
                </label>
                <div class="pw">
                  <SettingsInput
                    class="pw__field"
                    :disabled="editor.readOnly"
                    icon="bi bi-key"
                    :input-id="`${uid}-password`"
                    :invalid="Boolean(editor.errors.password)"
                    :model-value="editor.draft.password"
                    :placeholder="
                      editor.mode === 'create'
                        ? t(`${KEY}.fields.passwordPlaceholder`)
                        : t(`${KEY}.fields.keepPassword`)
                    "
                    :type="editor.passwordShown ? 'text' : 'password'"
                    @update:model-value="editor.setField('password', $event)"
                  />
                  <button
                    type="button"
                    class="pw__tool"
                    :aria-label="
                      editor.passwordShown ? t(`${KEY}.fields.hide`) : t(`${KEY}.fields.show`)
                    "
                    :title="
                      editor.passwordShown ? t(`${KEY}.fields.hide`) : t(`${KEY}.fields.show`)
                    "
                    :disabled="!editor.draft.password"
                    @click="editor.toggleReveal()"
                  >
                    <i
                      :class="editor.passwordShown ? 'bi bi-eye-slash' : 'bi bi-eye'"
                      aria-hidden="true"
                    ></i>
                  </button>
                </div>
                <p v-if="editor.errors.password" class="field__error">
                  {{ editor.errors.password }}
                </p>
                <PasswordStrength v-if="editor.draft.password" :password="editor.draft.password" />
              </div>
            </section>

            <!-- Status -->
            <section class="ie__section">
              <div class="ie__sec-head">
                <h3 class="ie__sec-title">{{ t(`${KEY}.sections.status`) }}</h3>
                <p class="ie__sec-hint">{{ t(`${KEY}.sections.statusHint`) }}</p>
              </div>

              <div class="field field--switch">
                <div class="field__switch-text">
                  <span class="field__label">{{ t(`${KEY}.fields.active`) }}</span>
                  <p class="field__hint">{{ t(`${KEY}.fields.activeHint`) }}</p>
                </div>
                <SettingsSwitch
                  :disabled="editor.readOnly"
                  :label="t(`${KEY}.fields.active`)"
                  :model-value="editor.draft.is_active"
                  @update:model-value="editor.setField('is_active', $event)"
                />
              </div>

              <p v-if="!editor.draft.is_active && editor.view?.plannedSections" class="ie__warn">
                <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                {{ t(`${KEY}.fields.inactiveWarning`, { count: editor.view.plannedSections }) }}
              </p>
            </section>
          </div>

          <footer class="ie__foot">
            <transition name="foot" mode="out-in">
              <div
                v-if="editor.confirmingDiscard"
                key="discard"
                class="ie__foot-row ie__foot-row--warn"
              >
                <p class="ie__status">
                  <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                  {{ t(`${KEY}.discardText`) }}
                </p>
                <div class="ie__foot-actions">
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

              <div v-else key="main" class="ie__foot-row">
                <p class="ie__status" role="status" aria-live="polite">
                  <template v-if="editor.serverError">
                    <span class="ie__error">
                      <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>
                      {{ editor.serverError }}
                    </span>
                  </template>
                  <template v-else-if="editor.readOnly">
                    <i class="bi bi-eye" aria-hidden="true"></i>
                    {{ t(`${KEY}.viewOnlyHint`) }}
                  </template>
                  <template v-else-if="editor.dirty">
                    <span class="ie__dot" aria-hidden="true"></span>
                    {{ t(`${KEY}.unsaved`) }}
                  </template>
                  <template v-else-if="editor.mode === 'edit'">{{
                    t(`${KEY}.noChanges`)
                  }}</template>
                </p>

                <div class="ie__foot-actions">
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
import { initialsOf } from '@/features/instructors/lib/instructorDirectory'
import LoadBar from '@/features/instructors/ui/components/LoadBar.vue'
import { entityName } from '@/features/organization/lib/orgStructure'
import PasswordStrength from '@/features/user-settings/ui/components/PasswordStrength.vue'
import SettingsInput from '@/features/user-settings/ui/components/SettingsInput.vue'
import SettingsSwitch from '@/features/user-settings/ui/components/SettingsSwitch.vue'
import UserAvatar from '@/features/users/ui/components/UserAvatar.vue'

const PAGE = 'pages.instructorsManagement'
const KEY = 'pages.instructorsManagement.editor'

const props = defineProps({
  /** The reactive object returned by useInstructorEditor. */
  editor: { type: Object, required: true },
  faculties: { type: Array, default: () => [] },
  canCreateSpecialization: { type: Boolean, default: false },
})

defineEmits(['create-specialization'])

const { t, locale } = useI18n()
const uid = `ie-${Math.random().toString(36).slice(2, 8)}`
const titleId = `${uid}-title`

function nameOf(entity) {
  return entityName(entity, locale.value)
}

function departmentLabel(option) {
  const name = entityName(option.entity, locale.value)
  return option.faculty ? `${entityName(option.faculty, locale.value)} — ${name}` : name
}

const previewName = computed(() => props.editor.draft.name.trim() || t(`${KEY}.untitled`))
const initials = computed(() => initialsOf(previewName.value))

const saveLabel = computed(() => {
  if (props.editor.saving) return t(`${KEY}.saving`)
  return props.editor.mode === 'edit' ? t(`${KEY}.save`) : t(`${KEY}.create`)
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
    ? panel.querySelector('.ie__close')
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
.ie {
  --tone: var(--ot-emerald);
  position: fixed;
  inset: 0;
  z-index: 95;
  display: flex;
  justify-content: flex-end;
}

.ie__scrim {
  position: absolute;
  inset: 0;
  background: rgba(12, 14, 38, 0.36);
  backdrop-filter: blur(5px);
  -webkit-backdrop-filter: blur(5px);
}

.ie__panel {
  position: relative;
  display: flex;
  flex-direction: column;
  width: min(660px, 100vw);
  height: 100%;
  background: var(--ot-bg);
  box-shadow: var(--ot-shadow-xl);
  outline: none;
}

/* ---- Header -------------------------------------------------------------------- */

.ie__head {
  position: relative;
  flex-shrink: 0;
  padding: 22px 26px;
  background: var(--ot-surface);
  border-bottom: 1px solid var(--ot-border);
  overflow: hidden;
}

.ie__cover {
  position: absolute;
  inset: 0;
  background: radial-gradient(
    120% 130% at 0% 0%,
    color-mix(in srgb, var(--tone) 20%, transparent),
    transparent 58%
  );
  pointer-events: none;
}

.ie__orb {
  position: absolute;
  top: -130px;
  inset-inline-start: -50px;
  width: 230px;
  height: 230px;
  border-radius: 50%;
  background: color-mix(in srgb, var(--tone) 55%, #fff);
  filter: blur(38px);
  opacity: 0.45;
  animation: orb 15s var(--ot-ease) infinite alternate;
}

@keyframes orb {
  100% {
    transform: translate3d(80px, 26px, 0) scale(1.18);
  }
}

.ie__mesh {
  position: absolute;
  inset: 0;
  background-image: radial-gradient(
    color-mix(in srgb, var(--tone) 22%, transparent) 1px,
    transparent 1px
  );
  background-size: 16px 16px;
  -webkit-mask-image: linear-gradient(to bottom, rgba(0, 0, 0, 0.55), transparent 80%);
  mask-image: linear-gradient(to bottom, rgba(0, 0, 0, 0.55), transparent 80%);
}

.ie__head-row {
  position: relative;
  display: flex;
  align-items: center;
  gap: 18px;
}

.ie__titles {
  flex: 1;
  min-width: 0;
}

.ie__eyebrow {
  margin: 0;
  font-size: 0.68rem;
  font-weight: 800;
  letter-spacing: 0.14em;
  text-transform: uppercase;
  color: #047857;
}

.ie__title {
  margin: 4px 0 0;
  font-size: clamp(1.2rem, 2.4vw, 1.55rem);
  font-weight: 800;
  letter-spacing: -0.03em;
  line-height: var(--ot-lh-tight);
  color: var(--ot-text);
  overflow-wrap: anywhere;
}

.ie__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-top: 9px;
}

.ie__chip {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  max-width: 100%;
  height: 24px;
  padding: 0 9px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--ot-surface) 70%, transparent);
  border: 1px solid var(--ot-border);
  color: var(--ot-text-muted);
  font-size: 0.7rem;
  font-weight: 700;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.ie__chip i {
  font-size: 10px;
}

.ie__chip--view {
  border-color: color-mix(in srgb, var(--ot-amber) 50%, transparent);
  color: #92400e;
}

.ie__close {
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

.ie__close:hover {
  color: var(--ot-text);
  transform: rotate(90deg);
}

.ie__close:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

/* ---- Body ---------------------------------------------------------------------- */

.ie__body {
  flex: 1;
  min-height: 0;
  overflow-y: auto;
  padding: 0 26px 32px;
  scrollbar-width: thin;
  scrollbar-color: var(--ot-border-strong) transparent;
}

.ie__section {
  padding-top: 22px;
  margin-top: 22px;
  border-top: 1px solid var(--ot-border);
}

.ie__section--first {
  margin-top: 0;
  border-top: none;
}

.ie__sec-head {
  margin-bottom: 16px;
}

.ie__sec-title {
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 800;
  letter-spacing: -0.02em;
  color: var(--ot-text);
}

.ie__sec-hint {
  margin: 4px 0 0;
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}

/* ---- The load panel --------------------------------------------------------------- */

.ie__load {
  display: grid;
  gap: 14px;
  padding: 16px;
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
}

.ie__facts {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  margin: 0;
  padding-top: 12px;
  border-top: 1px solid var(--ot-border-soft);
}

.ie__facts > div {
  display: grid;
  gap: 3px;
  padding-inline: 10px;
  border-inline-start: 1px solid var(--ot-border-soft);
  min-width: 0;
}

.ie__facts > div:first-child {
  padding-inline-start: 0;
  border-inline-start: none;
}

.ie__facts dt {
  font-size: 0.62rem;
  font-weight: 800;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: var(--ot-text-faint);
}

.ie__facts dd {
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

/* ---- Fields ------------------------------------------------------------------------ */

.ie__grid {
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

.ie__with-action {
  display: flex;
  align-items: center;
  gap: 8px;
}

.ie__with-action .select {
  flex: 1;
  min-width: 0;
}

.ie__add {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  flex-shrink: 0;
  height: 44px;
  padding: 0 12px;
  border: 1px dashed var(--ot-border-strong);
  border-radius: 12px;
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 800;
  color: var(--ot-text-muted);
  white-space: nowrap;
  cursor: pointer;
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.ie__add:hover {
  border-color: var(--ot-brand-400);
  color: var(--ot-brand-700);
}

.ie__add:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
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

.pw {
  display: flex;
  align-items: center;
  gap: 8px;
}

.pw__field {
  flex: 1;
  min-width: 0;
}

.pw__tool {
  display: grid;
  place-items: center;
  width: 44px;
  height: 44px;
  border: 1px solid var(--ot-border-strong);
  border-radius: 12px;
  background: var(--ot-surface);
  color: var(--ot-text-muted);
  font-size: 14px;
  cursor: pointer;
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.pw__tool:hover:not(:disabled) {
  border-color: var(--ot-brand-300);
  color: var(--ot-brand-700);
}

.pw__tool:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.pw__tool:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.ie__warn {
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

/* ---- Footer --------------------------------------------------------------------------- */

.ie__foot {
  flex-shrink: 0;
  padding: 14px 26px;
  background: var(--ot-surface);
  border-top: 1px solid var(--ot-border);
}

.ie__foot-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  min-height: 42px;
}

.ie__status {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text-muted);
}

.ie__foot-row--warn .ie__status {
  color: #92400e;
}

.ie__foot-row--warn .ie__status i {
  color: var(--ot-amber);
}

.ie__error {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  color: #be123c;
}

.ie__dot {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: var(--ot-amber);
}

.ie__foot-actions {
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

/* ---- Motion: slides in from the reading end ---------------------------------------------- */

.drawer-enter-active,
.drawer-leave-active {
  transition: opacity var(--ot-d-base) var(--ot-ease);
}

.drawer-enter-active .ie__panel {
  transition: transform var(--ot-d-slow) var(--ot-ease-out);
}

.drawer-leave-active .ie__panel {
  transition: transform var(--ot-d-base) var(--ot-ease);
}

.drawer-enter-from,
.drawer-leave-to {
  opacity: 0;
}

.drawer-enter-from .ie__panel,
.drawer-leave-to .ie__panel {
  transform: translateX(100%);
}

html[dir='rtl'] .drawer-enter-from .ie__panel,
html[dir='rtl'] .drawer-leave-to .ie__panel {
  transform: translateX(-100%);
}

@media (max-width: 640px) {
  .ie__head {
    padding: 18px;
  }

  .ie__body {
    padding-inline: 18px;
  }

  .ie__foot {
    padding: 12px 18px;
  }

  .ie__grid {
    grid-template-columns: minmax(0, 1fr);
  }

  .ie__with-action {
    flex-wrap: wrap;
  }

  .ie__foot-row {
    flex-direction: column;
    align-items: stretch;
  }

  .ie__foot-actions {
    justify-content: flex-end;
  }
}
</style>
