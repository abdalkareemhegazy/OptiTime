<template>
  <Teleport to="body">
    <transition name="drawer" @after-enter="focusFirst" @after-leave="restoreFocus">
      <div
        v-if="editor.open"
        class="rme"
        @keydown.esc.stop="editor.requestClose()"
        @keydown.tab="trapTab"
      >
        <div class="rme__scrim" aria-hidden="true" @click="editor.requestClose()"></div>

        <aside
          ref="panelEl"
          class="rme__panel"
          role="dialog"
          aria-modal="true"
          :aria-labelledby="titleId"
          tabindex="-1"
        >
          <header class="rme__head">
            <span class="rme__cover" aria-hidden="true">
              <span class="rme__orb"></span>
              <span class="rme__mesh"></span>
            </span>

            <div class="rme__head-row">
              <span class="rme__badge" aria-hidden="true">
                <i :class="typeIcon"></i>
              </span>
              <div class="rme__titles">
                <p class="rme__eyebrow">{{ t(`${KEY}.titles.${editor.mode}`) }}</p>
                <h2 :id="titleId" class="rme__title">{{ previewName }}</h2>
                <div class="rme__chips">
                  <span class="rme__chip">{{ t(`${PAGE}.types.${editor.draft.type}`) }}</span>
                  <span class="rme__chip">
                    {{ t(`${PAGE}.card.seats`, { count: editor.capacity }) }}
                  </span>
                  <span v-if="editor.view" class="rme__chip">
                    <i class="bi bi-calendar2-week" aria-hidden="true"></i>
                    {{ t(`${KEY}.sessionsChip`, { count: editor.view.sessions }) }}
                  </span>
                  <span v-if="editor.readOnly" class="rme__chip rme__chip--view">
                    <i class="bi bi-eye" aria-hidden="true"></i>
                    {{ t(`${KEY}.viewOnly`) }}
                  </span>
                </div>
              </div>
              <button
                type="button"
                class="rme__close"
                :aria-label="t(`${KEY}.close`)"
                @click="editor.requestClose()"
              >
                <i class="bi bi-x-lg" aria-hidden="true"></i>
              </button>
            </div>
          </header>

          <div class="rme__body">
            <!-- What the room is -->
            <section class="rme__section rme__section--first">
              <div class="rme__sec-head">
                <h3 class="rme__sec-title">{{ t(`${KEY}.sections.identity`) }}</h3>
                <p class="rme__sec-hint">{{ t(`${KEY}.sections.identityHint`) }}</p>
              </div>

              <div class="rme__grid">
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

                <div class="field field--full">
                  <span class="field__label">{{ t(`${KEY}.fields.type`) }}</span>
                  <div class="picks" role="radiogroup" :aria-label="t(`${KEY}.fields.type`)">
                    <button
                      v-for="option in ROOM_TYPES"
                      :key="option"
                      type="button"
                      class="picks__item"
                      :class="[`is-${option}`, { 'is-on': editor.draft.type === option }]"
                      role="radio"
                      :aria-checked="editor.draft.type === option ? 'true' : 'false'"
                      :disabled="editor.readOnly"
                      @click="editor.setField('type', option)"
                    >
                      <i :class="TYPE_ICONS[option]" aria-hidden="true"></i>
                      <span class="picks__label">{{ t(`${PAGE}.types.${option}`) }}</span>
                      <small>{{ t(`${KEY}.typeHint.${option}`) }}</small>
                    </button>
                  </div>
                  <p v-if="editor.errors.type" class="field__error">{{ editor.errors.type }}</p>
                </div>

                <div v-if="faculties.length" class="field field--full">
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
                  <label class="field__label" :for="`${uid}-capacity`">{{
                    t(`${KEY}.fields.capacity`)
                  }}</label>
                  <SettingsInput
                    :disabled="editor.readOnly"
                    icon="bi bi-people"
                    :input-id="`${uid}-capacity`"
                    :invalid="Boolean(editor.errors.capacity)"
                    :model-value="String(editor.draft.capacity ?? '')"
                    type="number"
                    @update:model-value="editor.setField('capacity', $event)"
                  />
                  <p v-if="editor.errors.capacity" class="field__error">
                    {{ editor.errors.capacity }}
                  </p>
                  <p v-else class="field__hint">{{ t(`${KEY}.fields.capacityHint`) }}</p>
                </div>

                <div class="field">
                  <span class="field__label">{{ t(`${KEY}.fields.status`) }}</span>
                  <div class="statuses" role="radiogroup" :aria-label="t(`${KEY}.fields.status`)">
                    <button
                      v-for="option in ROOM_STATUSES"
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
                      {{ t(`${PAGE}.status.${option}`) }}
                    </button>
                  </div>
                  <p v-if="editor.errors.status" class="field__error">{{ editor.errors.status }}</p>
                </div>
              </div>

              <p
                v-for="notice in editor.notices"
                :key="notice.key"
                class="rme__warn"
                :class="{ 'rme__warn--hard': notice.key === 'underLargest' }"
              >
                <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                {{
                  t(`${KEY}.notices.${notice.key}`, {
                    count: notice.count ?? 0,
                    from: notice.from ?? 0,
                    to: notice.to ?? 0,
                  })
                }}
              </p>
            </section>

            <!-- What is fitted in it -->
            <section class="rme__section">
              <div class="rme__sec-head">
                <h3 class="rme__sec-title">{{ t(`${KEY}.sections.kit`) }}</h3>
                <p class="rme__sec-hint">{{ t(`${KEY}.sections.kitHint`) }}</p>
              </div>

              <div class="kit">
                <div class="kit__bar">
                  <span class="kit__count">
                    {{ t(`${KEY}.kit.chosen`, { count: editor.draft.resource_ids.length }) }}
                  </span>
                  <button
                    v-if="canCreateResource && !editor.readOnly"
                    type="button"
                    class="kit__add"
                    @click="$emit('create-resource')"
                  >
                    <i class="bi bi-plus-lg" aria-hidden="true"></i>
                    {{ t(`${KEY}.kit.newResource`) }}
                  </button>
                </div>

                <label class="kit__search">
                  <i class="bi bi-search" aria-hidden="true"></i>
                  <input
                    :placeholder="t(`${KEY}.kit.search`)"
                    :aria-label="t(`${KEY}.kit.search`)"
                    spellcheck="false"
                    type="search"
                    :value="editor.resourceQuery"
                    @input="editor.setResourceQuery($event.target.value)"
                  />
                </label>

                <ul v-if="editor.resourceChoices.length" class="kit__list">
                  <li v-for="item in editor.resourceChoices" :key="item.id">
                    <button
                      type="button"
                      class="kpick"
                      :class="{ 'is-on': item.chosen }"
                      role="checkbox"
                      :aria-checked="item.chosen ? 'true' : 'false'"
                      :disabled="editor.readOnly || item.exhausted"
                      @click="editor.toggleResource(item.id)"
                    >
                      <span class="kpick__box" aria-hidden="true">
                        <i class="bi bi-check2"></i>
                      </span>
                      <span class="kpick__text">
                        <span class="kpick__name">{{ item.name }}</span>
                        <small>{{ item.type }}</small>
                      </span>
                      <span v-if="item.exhausted" class="kpick__state">
                        {{ t(`${KEY}.kit.noSpare`) }}
                      </span>
                      <span v-else-if="!item.chosen" class="kpick__spare">
                        {{ t(`${KEY}.kit.spare`, { count: item.spare }) }}
                      </span>
                    </button>
                  </li>
                </ul>

                <p v-else class="kit__empty">
                  {{ editor.resourceQuery ? t(`${KEY}.kit.noMatch`) : t(`${KEY}.kit.noResources`) }}
                </p>
              </div>
            </section>

            <!-- Where it is, and anything else -->
            <section class="rme__section">
              <div class="rme__sec-head">
                <h3 class="rme__sec-title">{{ t(`${KEY}.sections.place`) }}</h3>
                <p class="rme__sec-hint">{{ t(`${KEY}.sections.placeHint`) }}</p>
              </div>

              <div class="rme__grid">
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

          <footer class="rme__foot">
            <transition name="foot" mode="out-in">
              <div
                v-if="editor.confirmingDiscard"
                key="discard"
                class="rme__foot-row rme__foot-row--warn"
              >
                <p class="rme__status">
                  <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                  {{ t(`${KEY}.discardText`) }}
                </p>
                <div class="rme__foot-actions">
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

              <div v-else key="main" class="rme__foot-row">
                <p class="rme__status" role="status" aria-live="polite">
                  <template v-if="editor.serverError">
                    <span class="rme__error">
                      <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>
                      {{ editor.serverError }}
                    </span>
                  </template>
                  <template v-else-if="editor.readOnly">
                    <i class="bi bi-eye" aria-hidden="true"></i>
                    {{ t(`${KEY}.viewOnlyHint`) }}
                  </template>
                  <template v-else-if="editor.dirty">
                    <span class="rme__dot" aria-hidden="true"></span>
                    {{ t(`${KEY}.unsaved`) }}
                  </template>
                  <template v-else-if="editor.mode === 'edit'">{{
                    t(`${KEY}.noChanges`)
                  }}</template>
                </p>

                <div class="rme__foot-actions">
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
import { iconForType, ROOM_STATUSES, ROOM_TYPES } from '@/features/rooms/lib/roomDirectory'
import SettingsInput from '@/features/user-settings/ui/components/SettingsInput.vue'

const PAGE = 'pages.roomsManagement'
const KEY = 'pages.roomsManagement.editor'

const TYPE_ICONS = {
  class: 'bi bi-easel2',
  lab: 'bi bi-pc-display-horizontal',
  hall: 'bi bi-building',
}

const STATUS_ICONS = {
  available: 'bi bi-check2-circle',
  maintenance: 'bi bi-tools',
  unavailable: 'bi bi-slash-circle',
}

const props = defineProps({
  /** The reactive object returned by useRoomEditor. */
  editor: { type: Object, required: true },
  canCreateResource: { type: Boolean, default: false },
  /** The colleges a room can belong to; empty hides the choice entirely. */
  faculties: { type: Array, default: () => [] },
})

defineEmits(['create-resource'])

const { t, locale } = useI18n()

/** A college's name in the reading language, Arabic first. */
function facultyLabel(faculty) {
  const ar = `${faculty?.name_ar || ''}`.trim()
  const en = `${faculty?.name_en || ''}`.trim()
  return locale.value === 'ar' ? ar || en : en || ar
}
const uid = `rme-${Math.random().toString(36).slice(2, 8)}`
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
/* ---- Which college owns this room -------------------------------------- */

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

.rme {
  position: fixed;
  inset: 0;
  z-index: 1200;
  display: flex;
  justify-content: flex-end;
}

.rme__scrim {
  position: absolute;
  inset: 0;
  background: color-mix(in srgb, #0f172a 45%, transparent);
  backdrop-filter: blur(3px);
}

.rme__panel {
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

.rme__head {
  position: relative;
  flex: none;
  padding: 20px 22px 18px;
  overflow: hidden;
  background: linear-gradient(135deg, #eef2ff, #e0e7ff 55%, #c7d2fe);
  border-bottom: 1px solid var(--ot-border-soft);
}

.rme__cover {
  position: absolute;
  inset: 0;
  pointer-events: none;
}

.rme__orb {
  position: absolute;
  inset-block-start: -70px;
  inset-inline-end: -40px;
  width: 210px;
  height: 210px;
  border-radius: 50%;
  background: radial-gradient(circle at 35% 35%, rgba(79, 70, 229, 0.28), transparent 68%);
  filter: blur(6px);
  animation: float 11s var(--ot-ease-in-out) infinite;
}

@keyframes float {
  50% {
    transform: translate3d(-14px, 12px, 0) scale(1.07);
  }
}

.rme__mesh {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(color-mix(in srgb, #4338ca 9%, transparent) 1px, transparent 1px),
    linear-gradient(90deg, color-mix(in srgb, #4338ca 9%, transparent) 1px, transparent 1px);
  background-size: 26px 26px;
  mask-image: radial-gradient(circle at 82% 10%, #000, transparent 72%);
}

.rme__head-row {
  position: relative;
  display: flex;
  align-items: flex-start;
  gap: 14px;
}

.rme__badge {
  flex: none;
  display: grid;
  place-items: center;
  width: 48px;
  height: 48px;
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, #fff 68%, transparent);
  color: #4338ca;
  font-size: 20px;
}

.rme__titles {
  flex: 1;
  min-width: 0;
}

.rme__eyebrow {
  margin: 0 0 2px;
  font-size: 0.66rem;
  font-weight: 800;
  letter-spacing: 0.06em;
  text-transform: uppercase;
  color: #4338ca;
}

.rme__title {
  margin: 0 0 7px;
  font-size: var(--ot-t-lg);
  font-weight: 900;
  color: #1e1b4b;
  overflow-wrap: anywhere;
}

.rme__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.rme__chip {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  max-width: 100%;
  height: 22px;
  padding: 0 9px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, #fff 70%, transparent);
  color: #3730a3;
  font-size: 0.66rem;
  font-weight: 700;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.rme__chip i {
  font-size: 10px;
}

.rme__chip--view {
  background: color-mix(in srgb, #1e1b4b 12%, transparent);
}

.rme__close {
  flex: none;
  display: grid;
  place-items: center;
  width: 32px;
  height: 32px;
  border: none;
  border-radius: 9px;
  background: color-mix(in srgb, #fff 60%, transparent);
  color: #3730a3;
  font-size: 13px;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease-spring);
}

.rme__close:hover {
  background: #fff;
  transform: rotate(90deg);
}

.rme__close:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

/* ---- Body ------------------------------------------------------------------------- */

.rme__body {
  flex: 1;
  min-height: 0;
  overflow-y: auto;
  padding: 0 22px 20px;
}

.rme__section {
  padding: 18px 0;
  border-top: 1px solid var(--ot-border-soft);
}

.rme__section--first {
  border-top: none;
}

.rme__sec-head {
  margin-bottom: 12px;
}

.rme__sec-title {
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
}

.rme__sec-hint {
  margin: 2px 0 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.rme__grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 14px;
}

.field--full {
  grid-column: 1 / -1;
}

@media (max-width: 560px) {
  .rme__grid {
    grid-template-columns: minmax(0, 1fr);
  }
}

/* ---- Fields ----------------------------------------------------------------------- */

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
  border-color: var(--ot-brand-500);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--ot-brand-500) 17%, transparent);
}

.area:disabled {
  background: var(--ot-surface-2);
  color: var(--ot-text-muted);
}

/* ---- Type and status pickers --------------------------------------------------------- */

.picks {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 8px;
}

@media (max-width: 480px) {
  .picks {
    grid-template-columns: minmax(0, 1fr);
  }
}

.picks__item {
  --tone: var(--ot-brand-500);
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 2px;
  justify-items: center;
  padding: 10px 8px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  text-align: center;
  cursor: pointer;
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    background var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease-spring);
}

.picks__item.is-lab {
  --tone: #7c3aed;
}

.picks__item.is-hall {
  --tone: var(--ot-amber);
}

.picks__item i {
  font-size: 15px;
  color: var(--tone);
}

.picks__label {
  font-size: var(--ot-t-xs);
  font-weight: 800;
  color: var(--ot-text);
}

.picks__item small {
  font-size: 0.6rem;
  color: var(--ot-text-faint);
  line-height: 1.3;
}

.picks__item:hover:not(:disabled) {
  transform: translateY(-1px);
  border-color: color-mix(in srgb, var(--tone) 45%, var(--ot-border));
}

.picks__item.is-on {
  border-color: var(--tone);
  background: color-mix(in srgb, var(--tone) 9%, var(--ot-surface));
}

.picks__item:disabled {
  cursor: not-allowed;
  opacity: 0.65;
}

.picks__item:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.statuses {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.statuses__item {
  --tone: var(--ot-text-faint);
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 34px;
  padding: 0 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  color: var(--ot-text-muted);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  cursor: pointer;
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.statuses__item.is-available {
  --tone: var(--ot-emerald);
}

.statuses__item.is-maintenance {
  --tone: var(--ot-amber);
}

.statuses__item i {
  font-size: 12px;
  color: var(--tone);
}

.statuses__item.is-on {
  border-color: var(--tone);
  background: color-mix(in srgb, var(--tone) 10%, var(--ot-surface));
  color: var(--ot-text);
}

.statuses__item:disabled {
  cursor: not-allowed;
  opacity: 0.65;
}

.statuses__item:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

/* ---- Kit picker ------------------------------------------------------------------------ */

.kit {
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface-2);
  overflow: hidden;
}

.kit__bar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  padding: 10px 12px;
  border-bottom: 1px solid var(--ot-border-soft);
}

.kit__count {
  font-size: var(--ot-t-xs);
  font-weight: 800;
  color: var(--ot-text);
}

.kit__add {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  border: none;
  background: none;
  padding: 0;
  font: inherit;
  font-size: 0.66rem;
  font-weight: 800;
  color: var(--ot-brand-600);
  cursor: pointer;
}

.kit__add:hover {
  text-decoration: underline;
}

.kit__search {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 8px 12px;
  border-bottom: 1px solid var(--ot-border-soft);
  background: var(--ot-surface);
}

.kit__search i {
  color: var(--ot-text-faint);
  font-size: 12px;
}

.kit__search input {
  flex: 1;
  min-width: 0;
  border: none;
  background: none;
  font: inherit;
  font-size: var(--ot-t-xs);
  color: var(--ot-text);
}

.kit__search input:focus {
  outline: none;
}

.kit__search input::-webkit-search-cancel-button {
  display: none;
}

.kit__list {
  margin: 0;
  padding: 0;
  max-height: 240px;
  overflow-y: auto;
  list-style: none;
}

.kpick {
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

.kpick:hover:not(:disabled) {
  background: color-mix(in srgb, var(--ot-brand-500) 6%, transparent);
}

.kpick:disabled {
  cursor: not-allowed;
  opacity: 0.5;
}

.kpick:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.kpick__box {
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

.kpick__box i {
  opacity: 0;
  transform: scale(0.6);
  transition:
    opacity var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease-spring);
}

.kpick.is-on .kpick__box {
  border-color: var(--ot-brand-600);
  background: var(--ot-brand-600);
}

.kpick.is-on .kpick__box i {
  opacity: 1;
  transform: none;
}

.kpick__text {
  flex: 1;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 1px;
  min-width: 0;
}

.kpick__name {
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.kpick__text small {
  font-size: 0.62rem;
  color: var(--ot-text-faint);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.kpick__state,
.kpick__spare {
  flex: none;
  padding: 2px 7px;
  border-radius: var(--ot-r-pill);
  font-size: 0.6rem;
  font-weight: 800;
  white-space: nowrap;
}

.kpick__state {
  background: color-mix(in srgb, var(--ot-amber) 15%, transparent);
  color: #b45309;
}

.kpick__spare {
  background: var(--ot-surface-3);
  color: var(--ot-text-faint);
}

.kit__empty {
  margin: 0;
  padding: 20px 12px;
  text-align: center;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

/* ---- Notices --------------------------------------------------------------------------- */

.rme__warn {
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

.rme__warn--hard {
  background: color-mix(in srgb, var(--ot-danger) 10%, transparent);
  color: #be123c;
}

.rme__warn i {
  margin-top: 2px;
  font-size: 12px;
}

/* ---- Foot ------------------------------------------------------------------------------- */

.rme__foot {
  flex: none;
  padding: 12px 22px;
  border-top: 1px solid var(--ot-border-soft);
  background: var(--ot-surface-2);
}

.rme__foot-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 14px;
}

.rme__foot-row--warn {
  flex-wrap: wrap;
}

.rme__status {
  display: flex;
  align-items: center;
  gap: 7px;
  margin: 0;
  min-width: 0;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text-muted);
}

.rme__error {
  display: flex;
  align-items: center;
  gap: 7px;
  color: #be123c;
}

.rme__dot {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: var(--ot-brand-500);
  animation: pulse 1.7s var(--ot-ease-in-out) infinite;
}

@keyframes pulse {
  50% {
    opacity: 0.35;
  }
}

.rme__foot-actions {
  display: flex;
  align-items: center;
  gap: 8px;
}

/* ---- Motion ------------------------------------------------------------------------------- */

.drawer-enter-active .rme__panel,
.drawer-leave-active .rme__panel {
  transition: transform var(--ot-d-base) var(--ot-ease-out);
}

.drawer-enter-active .rme__scrim,
.drawer-leave-active .rme__scrim {
  transition: opacity var(--ot-d-base) var(--ot-ease);
}

.drawer-enter-from .rme__panel,
.drawer-leave-to .rme__panel {
  transform: translateX(100%);
}

html[dir='rtl'] .drawer-enter-from .rme__panel,
html[dir='rtl'] .drawer-leave-to .rme__panel {
  transform: translateX(-100%);
}

.drawer-enter-from .rme__scrim,
.drawer-leave-to .rme__scrim {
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
  .rme__orb,
  .rme__dot {
    animation: none;
  }

  .drawer-enter-active .rme__panel,
  .drawer-leave-active .rme__panel {
    transition: none;
  }
}
</style>
