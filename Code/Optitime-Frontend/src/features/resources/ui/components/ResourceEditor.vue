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
          tabindex="-1"
        >
          <header class="re__head">
            <span class="re__cover" aria-hidden="true">
              <span class="re__orb"></span>
              <span class="re__mesh"></span>
            </span>

            <div class="re__head-row">
              <span class="re__badge" aria-hidden="true">
                <i :class="typeIcon"></i>
              </span>
              <div class="re__titles">
                <p class="re__eyebrow">{{ t(`${KEY}.titles.${editor.mode}`) }}</p>
                <h2 :id="titleId" class="re__title">{{ previewName }}</h2>
                <div class="re__chips">
                  <span v-if="editor.draft.type" class="re__chip">{{ editor.draft.type }}</span>
                  <span class="re__chip">
                    {{ t(`${KEY}.unitsChip`, { count: editor.quantity }) }}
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
          </header>

          <div class="re__body">
            <!-- Identity -->
            <section class="re__section re__section--first">
              <div class="re__sec-head">
                <h3 class="re__sec-title">{{ t(`${KEY}.sections.identity`) }}</h3>
                <p class="re__sec-hint">{{ t(`${KEY}.sections.identityHint`) }}</p>
              </div>

              <div class="re__grid">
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

                <div class="field">
                  <label class="field__label" :for="`${uid}-type`">{{
                    t(`${KEY}.fields.type`)
                  }}</label>
                  <SettingsInput
                    :disabled="editor.readOnly"
                    icon="bi bi-tag"
                    :input-id="`${uid}-type`"
                    :invalid="Boolean(editor.errors.type)"
                    :list-id="`${uid}-types`"
                    :model-value="editor.draft.type"
                    :placeholder="t(`${KEY}.fields.typePlaceholder`)"
                    @update:model-value="editor.setField('type', $event)"
                  />
                  <datalist :id="`${uid}-types`">
                    <option v-for="option in COMMON_TYPES" :key="option" :value="option"></option>
                  </datalist>
                  <p v-if="editor.errors.type" class="field__error">{{ editor.errors.type }}</p>
                  <p v-else class="field__hint">{{ t(`${KEY}.fields.typeHint`) }}</p>
                </div>

                <div v-if="faculties.length" class="field">
                  <label class="field__label" :for="`${uid}-faculty`">
                    {{ t('common.faculty.label') }}
                  </label>
                  <div class="owner">
                    <i class="bi bi-buildings owner__icon" aria-hidden="true"></i>
                    <select
                      :id="`${uid}-faculty`"
                      class="owner__select"
                      :disabled="editor.readOnly"
                      :value="editor.draft.faculty_id"
                      @change="editor.setField('faculty_id', $event.target.value)"
                    >
                      <option value="">{{ t('common.faculty.sharedOption') }}</option>
                      <option v-for="faculty in faculties" :key="faculty.id" :value="faculty.id">
                        {{ facultyLabel(faculty) }}
                      </option>
                    </select>
                    <i class="bi bi-chevron-down owner__chev" aria-hidden="true"></i>
                  </div>
                  <p class="field__hint">{{ t(`${KEY}.fields.facultyHint`) }}</p>
                </div>

                <div class="field">
                  <label class="field__label" :for="`${uid}-quantity`">{{
                    t(`${KEY}.fields.quantity`)
                  }}</label>
                  <SettingsInput
                    :disabled="editor.readOnly"
                    icon="bi bi-123"
                    :input-id="`${uid}-quantity`"
                    :invalid="Boolean(editor.errors.quantity)"
                    :model-value="String(editor.draft.quantity ?? '')"
                    type="number"
                    @update:model-value="editor.setField('quantity', $event)"
                  />
                  <p v-if="editor.errors.quantity" class="field__error">
                    {{ editor.errors.quantity }}
                  </p>
                  <p v-else class="field__hint">{{ t(`${KEY}.fields.quantityHint`) }}</p>
                </div>
              </div>
            </section>

            <!-- Where the units are installed -->
            <section class="re__section">
              <div class="re__sec-head">
                <h3 class="re__sec-title">{{ t(`${KEY}.sections.rooms`) }}</h3>
                <p class="re__sec-hint">{{ t(`${KEY}.sections.roomsHint`) }}</p>
              </div>

              <div class="deploy">
                <div class="deploy__bar">
                  <span class="deploy__count">
                    {{
                      t(`${KEY}.deploy.chosen`, {
                        count: editor.chosenCount,
                        total: editor.quantity,
                      })
                    }}
                  </span>
                  <span class="deploy__spare" :class="{ 'is-empty': editor.outOfStock }">{{
                    t(`${KEY}.deploy.spare`, { count: editor.spare })
                  }}</span>
                  <button
                    v-if="editor.chosenCount && !editor.readOnly"
                    type="button"
                    class="deploy__clear"
                    @click="editor.clearRooms()"
                  >
                    {{ t(`${KEY}.deploy.clear`) }}
                  </button>
                </div>

                <label class="deploy__search">
                  <i class="bi bi-search" aria-hidden="true"></i>
                  <input
                    :disabled="!editor.roomChoices.length && !editor.roomQuery"
                    :placeholder="t(`${KEY}.deploy.search`)"
                    :aria-label="t(`${KEY}.deploy.search`)"
                    spellcheck="false"
                    type="search"
                    :value="editor.roomQuery"
                    @input="editor.setRoomQuery($event.target.value)"
                  />
                </label>

                <ul v-if="editor.roomChoices.length" class="deploy__list">
                  <li v-for="room in editor.roomChoices" :key="room.id">
                    <button
                      type="button"
                      class="rpick"
                      :class="{ 'is-on': room.chosen }"
                      role="checkbox"
                      :aria-checked="room.chosen ? 'true' : 'false'"
                      :disabled="editor.readOnly || (!room.chosen && editor.outOfStock)"
                      @click="editor.toggleRoom(room.id)"
                    >
                      <span class="rpick__box" aria-hidden="true">
                        <i class="bi bi-check2"></i>
                      </span>
                      <span class="rpick__text">
                        <span class="rpick__name">{{ room.name }}</span>
                        <small>
                          {{ t(`${PAGE}.roomTypes.${room.type}`) }}
                          <template v-if="room.location"> · {{ room.location }}</template>
                        </small>
                      </span>
                      <span v-if="room.status !== 'available'" class="rpick__state">
                        {{ t(`${PAGE}.status.${room.status}`) }}
                      </span>
                    </button>
                  </li>
                </ul>

                <p v-else class="deploy__empty">
                  {{ editor.roomQuery ? t(`${KEY}.deploy.noMatch`) : t(`${KEY}.deploy.noRooms`) }}
                </p>
              </div>
            </section>

            <!-- Condition and placement -->
            <section class="re__section">
              <div class="re__sec-head">
                <h3 class="re__sec-title">{{ t(`${KEY}.sections.condition`) }}</h3>
                <p class="re__sec-hint">{{ t(`${KEY}.sections.conditionHint`) }}</p>
              </div>

              <div class="statuses" role="radiogroup" :aria-label="t(`${KEY}.fields.status`)">
                <button
                  v-for="option in RESOURCE_STATUSES"
                  :key="option"
                  type="button"
                  class="statuses__item"
                  :class="[`is-${option}`, { 'is-on': editor.draft.status === option }]"
                  role="radio"
                  :aria-checked="editor.draft.status === option ? 'true' : 'false'"
                  :disabled="editor.readOnly"
                  @click="editor.setField('status', option)"
                >
                  <i :class="STATUS_ICONS[option]" aria-hidden="true"></i>
                  <span class="statuses__label">{{ t(`${PAGE}.status.${option}`) }}</span>
                  <small>{{ t(`${KEY}.statusHint.${option}`) }}</small>
                </button>
              </div>

              <div class="re__grid re__grid--gap">
                <div class="field">
                  <label class="field__label" :for="`${uid}-loc-ar`">{{
                    t(`${KEY}.fields.locationAr`)
                  }}</label>
                  <SettingsInput
                    :disabled="editor.readOnly"
                    icon="bi bi-geo-alt"
                    :input-id="`${uid}-loc-ar`"
                    :model-value="editor.draft.location_ar"
                    :placeholder="t(`${KEY}.fields.locationPlaceholder`)"
                    @update:model-value="editor.setField('location_ar', $event)"
                  />
                </div>

                <div class="field">
                  <label class="field__label" :for="`${uid}-loc-en`">{{
                    t(`${KEY}.fields.locationEn`)
                  }}</label>
                  <SettingsInput
                    :disabled="editor.readOnly"
                    icon="bi bi-geo-alt"
                    :input-id="`${uid}-loc-en`"
                    :model-value="editor.draft.location_en"
                    :placeholder="t(`${KEY}.fields.locationPlaceholder`)"
                    @update:model-value="editor.setField('location_en', $event)"
                  />
                </div>
              </div>

              <p
                v-for="notice in editor.notices"
                :key="notice.key"
                class="re__warn"
                :class="{ 're__warn--info': notice.key === 'idle' }"
              >
                <i
                  :class="
                    notice.key === 'idle'
                      ? 'bi bi-info-circle-fill'
                      : 'bi bi-exclamation-triangle-fill'
                  "
                  aria-hidden="true"
                ></i>
                {{ t(`${KEY}.notices.${notice.key}`, { count: notice.count ?? 0 }) }}
              </p>
            </section>

            <!-- Notes -->
            <section class="re__section">
              <div class="re__sec-head">
                <h3 class="re__sec-title">{{ t(`${KEY}.sections.notes`) }}</h3>
                <p class="re__sec-hint">{{ t(`${KEY}.sections.notesHint`) }}</p>
              </div>

              <div class="re__grid">
                <div class="field">
                  <label class="field__label" :for="`${uid}-notes-ar`">{{
                    t(`${KEY}.fields.notesAr`)
                  }}</label>
                  <textarea
                    :id="`${uid}-notes-ar`"
                    class="area"
                    :disabled="editor.readOnly"
                    :placeholder="t(`${KEY}.fields.notesPlaceholder`)"
                    rows="3"
                    :value="editor.draft.notes_ar"
                    @input="editor.setField('notes_ar', $event.target.value)"
                  ></textarea>
                </div>

                <div class="field">
                  <label class="field__label" :for="`${uid}-notes-en`">{{
                    t(`${KEY}.fields.notesEn`)
                  }}</label>
                  <textarea
                    :id="`${uid}-notes-en`"
                    class="area"
                    :disabled="editor.readOnly"
                    :placeholder="t(`${KEY}.fields.notesPlaceholder`)"
                    rows="3"
                    :value="editor.draft.notes_en"
                    @input="editor.setField('notes_en', $event.target.value)"
                  ></textarea>
                </div>
              </div>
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
                  <template v-else-if="editor.dirty">
                    <span class="re__dot" aria-hidden="true"></span>
                    {{ t(`${KEY}.unsaved`) }}
                  </template>
                  <template v-else-if="editor.mode === 'edit'">{{
                    t(`${KEY}.noChanges`)
                  }}</template>
                </p>

                <div class="re__foot-actions">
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
import {
  COMMON_TYPES,
  iconForType,
  RESOURCE_STATUSES,
} from '@/features/resources/lib/resourceInventory'
import SettingsInput from '@/features/user-settings/ui/components/SettingsInput.vue'

const PAGE = 'pages.resourcesManagement'
const KEY = 'pages.resourcesManagement.editor'

const STATUS_ICONS = {
  available: 'bi bi-check2-circle',
  maintenance: 'bi bi-tools',
  unavailable: 'bi bi-slash-circle',
}

const props = defineProps({
  /** The reactive object returned by useResourceEditor. */
  editor: { type: Object, required: true },
  /** The colleges equipment can belong to; empty hides the choice entirely. */
  faculties: { type: Array, default: () => [] },
})

const { t, locale } = useI18n()

/** A college's name in the reading language, Arabic first. */
function facultyLabel(faculty) {
  const ar = `${faculty?.name_ar || ''}`.trim()
  const en = `${faculty?.name_en || ''}`.trim()
  return locale.value === 'ar' ? ar || en : en || ar
}
const uid = `re-${Math.random().toString(36).slice(2, 8)}`
const titleId = `${uid}-title`
const panelEl = ref(null)
let lastFocused = null

const previewName = computed(() => {
  const draft = props.editor.draft
  return draft.name_en.trim() || draft.name_ar.trim() || t(`${KEY}.untitled`)
})

const typeIcon = computed(() => iconForType(props.editor.draft.type))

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
/* ---- Which college owns this equipment --------------------------------- */

.owner {
  position: relative;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
}

.owner__select {
  inline-size: 100%;
  appearance: none;
  padding-block: 0.65rem;
  padding-inline: 2.3rem 2.1rem;
  border: 1px solid var(--ot-border, #e7e9f6);
  border-radius: var(--ot-r-sm, 12px);
  background: var(--ot-surface, #fff);
  color: var(--ot-text, #14162e);
  font: inherit;
  font-size: 0.88rem;
  cursor: pointer;
  transition:
    border-color 0.18s ease,
    box-shadow 0.18s ease;
}

.owner__select:focus-visible {
  outline: none;
  border-color: var(--ot-brand-400, #837dfc);
  box-shadow: var(--ot-ring);
}

.owner__select:disabled {
  opacity: 0.62;
  cursor: not-allowed;
}

.owner__icon,
.owner__chev {
  position: absolute;
  inset-block-start: 50%;
  transform: translateY(-50%);
  pointer-events: none;
  color: var(--ot-text-faint, #9298b8);
  font-size: 0.85rem;
}

.owner__icon {
  inset-inline-start: 0.85rem;
}

.owner__chev {
  inset-inline-end: 0.85rem;
}

.re {
  position: fixed;
  inset: 0;
  z-index: 1200;
  display: flex;
  justify-content: flex-end;
}

.re__scrim {
  position: absolute;
  inset: 0;
  background: color-mix(in srgb, #0f172a 45%, transparent);
  backdrop-filter: blur(3px);
}

.re__panel {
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

.re__head {
  position: relative;
  flex: none;
  padding: 20px 22px 18px;
  overflow: hidden;
  background: linear-gradient(135deg, #f5f3ff, #ede9fe 55%, #ddd6fe);
  border-bottom: 1px solid var(--ot-border-soft);
}

.re__cover {
  position: absolute;
  inset: 0;
  pointer-events: none;
}

.re__orb {
  position: absolute;
  inset-block-start: -70px;
  inset-inline-end: -40px;
  width: 210px;
  height: 210px;
  border-radius: 50%;
  background: radial-gradient(circle at 35% 35%, rgba(124, 58, 237, 0.28), transparent 68%);
  filter: blur(6px);
  animation: float 11s var(--ot-ease-in-out) infinite;
}

@keyframes float {
  50% {
    transform: translate3d(-14px, 12px, 0) scale(1.07);
  }
}

.re__mesh {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(color-mix(in srgb, #6d28d9 9%, transparent) 1px, transparent 1px),
    linear-gradient(90deg, color-mix(in srgb, #6d28d9 9%, transparent) 1px, transparent 1px);
  background-size: 26px 26px;
  mask-image: radial-gradient(circle at 82% 10%, #000, transparent 72%);
}

.re__head-row {
  position: relative;
  display: flex;
  align-items: flex-start;
  gap: 14px;
}

.re__badge {
  flex: none;
  display: grid;
  place-items: center;
  width: 48px;
  height: 48px;
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, #fff 68%, transparent);
  color: #6d28d9;
  font-size: 20px;
}

.re__titles {
  flex: 1;
  min-width: 0;
}

.re__eyebrow {
  margin: 0 0 2px;
  font-size: 0.66rem;
  font-weight: 800;
  letter-spacing: 0.06em;
  text-transform: uppercase;
  color: #6d28d9;
}

.re__title {
  margin: 0 0 7px;
  font-size: var(--ot-t-lg);
  font-weight: 900;
  color: #2e1065;
  overflow-wrap: anywhere;
}

.re__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.re__chip {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  max-width: 100%;
  height: 22px;
  padding: 0 9px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, #fff 70%, transparent);
  color: #5b21b6;
  font-size: 0.66rem;
  font-weight: 700;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.re__chip i {
  font-size: 10px;
}

.re__chip--view {
  background: color-mix(in srgb, #2e1065 12%, transparent);
}

.re__close {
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

.re__close:hover {
  background: #fff;
  transform: rotate(90deg);
}

.re__close:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

/* ---- Body ------------------------------------------------------------------------- */

.re__body {
  flex: 1;
  min-height: 0;
  overflow-y: auto;
  padding: 0 22px 20px;
}

.re__section {
  padding: 18px 0;
  border-top: 1px solid var(--ot-border-soft);
}

.re__section--first {
  border-top: none;
}

.re__sec-head {
  margin-bottom: 12px;
}

.re__sec-title {
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
}

.re__sec-hint {
  margin: 2px 0 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.re__grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 14px;
}

.re__grid--gap {
  margin-top: 14px;
}

@media (max-width: 560px) {
  .re__grid {
    grid-template-columns: minmax(0, 1fr);
  }
}

/* ---- Fields ----------------------------------------------------------------------- */

.field {
  display: grid;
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

.area {
  width: 100%;
  padding: 9px 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
  resize: vertical;
}

.area:focus {
  outline: none;
  border-color: #7c3aed;
  box-shadow: 0 0 0 3px color-mix(in srgb, #7c3aed 17%, transparent);
}

.area:disabled {
  background: var(--ot-surface-2);
  color: var(--ot-text-muted);
}

/* ---- Deployment ------------------------------------------------------------------- */

.deploy {
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface-2);
  overflow: hidden;
}

.deploy__bar {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 10px 12px;
  border-bottom: 1px solid var(--ot-border-soft);
}

.deploy__count {
  font-size: var(--ot-t-xs);
  font-weight: 800;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.deploy__spare {
  flex: 1;
  font-size: 0.66rem;
  font-weight: 700;
  color: #047857;
}

.deploy__spare.is-empty {
  color: #b45309;
}

.deploy__clear {
  border: none;
  background: none;
  padding: 0;
  font: inherit;
  font-size: 0.66rem;
  font-weight: 800;
  color: var(--ot-text-muted);
  text-decoration: underline;
  cursor: pointer;
}

.deploy__clear:hover {
  color: #be123c;
}

.deploy__search {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 8px 12px;
  border-bottom: 1px solid var(--ot-border-soft);
  background: var(--ot-surface);
}

.deploy__search i {
  color: var(--ot-text-faint);
  font-size: 12px;
}

.deploy__search input {
  flex: 1;
  min-width: 0;
  border: none;
  background: none;
  font: inherit;
  font-size: var(--ot-t-xs);
  color: var(--ot-text);
}

.deploy__search input:focus {
  outline: none;
}

.deploy__search input::-webkit-search-cancel-button {
  display: none;
}

.deploy__list {
  margin: 0;
  padding: 0;
  max-height: 260px;
  overflow-y: auto;
  list-style: none;
}

.rpick {
  display: flex;
  align-items: center;
  gap: 10px;
  width: 100%;
  padding: 9px 12px;
  border: none;
  border-bottom: 1px solid var(--ot-border-soft);
  background: none;
  text-align: start;
  cursor: pointer;
  transition: background var(--ot-d-fast) var(--ot-ease);
}

.rpick:hover:not(:disabled) {
  background: color-mix(in srgb, #7c3aed 6%, transparent);
}

.rpick:disabled {
  cursor: not-allowed;
  opacity: 0.45;
}

.rpick:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.rpick__box {
  flex: none;
  display: grid;
  place-items: center;
  width: 18px;
  height: 18px;
  border: 1.5px solid var(--ot-border);
  border-radius: 5px;
  background: var(--ot-surface);
  color: #fff;
  font-size: 10px;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    border-color var(--ot-d-fast) var(--ot-ease);
}

.rpick__box i {
  opacity: 0;
  transform: scale(0.6);
  transition:
    opacity var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease-spring);
}

.rpick.is-on .rpick__box {
  border-color: #7c3aed;
  background: #7c3aed;
}

.rpick.is-on .rpick__box i {
  opacity: 1;
  transform: none;
}

.rpick__text {
  flex: 1;
  display: grid;
  gap: 1px;
  min-width: 0;
}

.rpick__name {
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.rpick__text small {
  font-size: 0.62rem;
  color: var(--ot-text-faint);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.rpick__state {
  flex: none;
  padding: 2px 7px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--ot-amber) 15%, transparent);
  color: #b45309;
  font-size: 0.6rem;
  font-weight: 800;
}

.deploy__empty {
  margin: 0;
  padding: 20px 12px;
  text-align: center;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

/* ---- Status picker ------------------------------------------------------------------ */

.statuses {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 8px;
}

@media (max-width: 480px) {
  .statuses {
    grid-template-columns: minmax(0, 1fr);
  }
}

.statuses__item {
  --tone: var(--ot-text-faint);
  display: grid;
  gap: 2px;
  justify-items: center;
  padding: 10px 8px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  color: var(--ot-text-muted);
  text-align: center;
  cursor: pointer;
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    background var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease-spring);
}

.statuses__item.is-available {
  --tone: var(--ot-emerald);
}

.statuses__item.is-maintenance {
  --tone: var(--ot-amber);
}

.statuses__item.is-unavailable {
  --tone: var(--ot-text-faint);
}

.statuses__item i {
  font-size: 15px;
  color: var(--tone);
}

.statuses__label {
  font-size: var(--ot-t-xs);
  font-weight: 800;
  color: var(--ot-text);
}

.statuses__item small {
  font-size: 0.6rem;
  color: var(--ot-text-faint);
  line-height: 1.3;
}

.statuses__item:hover:not(:disabled) {
  transform: translateY(-1px);
  border-color: color-mix(in srgb, var(--tone) 45%, var(--ot-border));
}

.statuses__item.is-on {
  border-color: var(--tone);
  background: color-mix(in srgb, var(--tone) 9%, var(--ot-surface));
}

.statuses__item:disabled {
  cursor: not-allowed;
  opacity: 0.65;
}

.statuses__item:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

/* ---- Notices -------------------------------------------------------------------------- */

.re__warn {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  margin: 12px 0 0;
  padding: 9px 12px;
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, var(--ot-amber) 13%, transparent);
  color: #92400e;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  line-height: 1.5;
}

.re__warn--info {
  background: color-mix(in srgb, var(--ot-cyan) 13%, transparent);
  color: #0e7490;
}

.re__warn i {
  margin-top: 2px;
  font-size: 12px;
}

/* ---- Foot ------------------------------------------------------------------------------ */

.re__foot {
  flex: none;
  padding: 12px 22px;
  border-top: 1px solid var(--ot-border-soft);
  background: var(--ot-surface-2);
}

.re__foot-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 14px;
}

.re__foot-row--warn {
  flex-wrap: wrap;
}

.re__status {
  display: flex;
  align-items: center;
  gap: 7px;
  margin: 0;
  min-width: 0;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text-muted);
}

.re__error {
  display: flex;
  align-items: center;
  gap: 7px;
  color: #be123c;
}

.re__dot {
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

.re__foot-actions {
  display: flex;
  align-items: center;
  gap: 8px;
}

/* ---- Motion ------------------------------------------------------------------------------ */

.drawer-enter-active .re__panel,
.drawer-leave-active .re__panel {
  transition: transform var(--ot-d-base) var(--ot-ease-out);
}

.drawer-enter-active .re__scrim,
.drawer-leave-active .re__scrim {
  transition: opacity var(--ot-d-base) var(--ot-ease);
}

.drawer-enter-from .re__panel,
.drawer-leave-to .re__panel {
  transform: translateX(100%);
}

html[dir='rtl'] .drawer-enter-from .re__panel,
html[dir='rtl'] .drawer-leave-to .re__panel {
  transform: translateX(-100%);
}

.drawer-enter-from .re__scrim,
.drawer-leave-to .re__scrim {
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
  .re__orb,
  .re__dot {
    animation: none;
  }

  .drawer-enter-active .re__panel,
  .drawer-leave-active .re__panel {
    transition: none;
  }
}
</style>
