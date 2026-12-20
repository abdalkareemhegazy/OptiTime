<template>
  <div class="pe" :style="{ '--role': color }">
    <!-- Search and "start from" -->
    <div class="pe__bar">
      <label class="pe__search">
        <i class="bi bi-search" aria-hidden="true"></i>
        <input
          v-model="search"
          type="search"
          :placeholder="t(`${KEY}.search`)"
          :aria-label="t(`${KEY}.search`)"
          spellcheck="false"
        />
        <button
          v-if="search"
          type="button"
          class="pe__clear"
          :aria-label="t(`${KEY}.clearSearch`)"
          @click="search = ''"
        >
          <i class="bi bi-x-lg" aria-hidden="true"></i>
        </button>
      </label>

      <label v-if="!readOnly && presets.length" class="pe__preset">
        <i class="bi bi-magic" aria-hidden="true"></i>
        <select :aria-label="t(`${KEY}.startFrom`)" @change="applyPreset">
          <option value="" disabled selected>{{ t(`${KEY}.startFrom`) }}</option>
          <option v-for="preset in presets" :key="preset.id" :value="preset.id">
            {{ preset.name }}
          </option>
        </select>
        <i class="bi bi-chevron-down pe__preset-chev" aria-hidden="true"></i>
      </label>
    </div>

    <!-- Totals and bulk actions -->
    <div class="pe__summary">
      <div class="pe__count">
        <strong>{{ selected.size }}</strong>
        <span>{{ t(`${KEY}.count`, { total: catalog.total }) }}</span>
      </div>
      <span class="pe__meter" aria-hidden="true">
        <span
          :style="{ '--w': `${catalog.total ? (selected.size / catalog.total) * 100 : 0}%` }"
        ></span>
      </span>
      <div class="pe__links">
        <template v-if="!readOnly">
          <button type="button" class="pe__link" @click="setAll(true)">
            {{ t(`${KEY}.selectAll`) }}
          </button>
          <button type="button" class="pe__link" @click="setAll(false)">
            {{ t(`${KEY}.clearAll`) }}
          </button>
          <span class="pe__sep" aria-hidden="true"></span>
        </template>
        <button type="button" class="pe__link" @click="expandAll">
          {{ t(`${KEY}.expandAll`) }}
        </button>
        <button type="button" class="pe__link" @click="collapseAll">
          {{ t(`${KEY}.collapseAll`) }}
        </button>
      </div>
    </div>

    <p v-if="!readOnly" class="pe__note">
      <i class="bi bi-info-circle" aria-hidden="true"></i>
      {{ t(`${KEY}.dependencyNote`) }}
    </p>

    <!-- Domains -->
    <div v-if="visibleDomains.length" class="pe__domains">
      <section
        v-for="({ domain, resources }, index) in visibleDomains"
        :key="domain.key"
        class="pd"
        :class="{ 'is-open': isOpen(domain.key) }"
        :style="{ '--tone': domain.color, '--d': index }"
      >
        <div class="pd__head">
          <button
            type="button"
            class="tri"
            :class="`is-${stateOf(domain.codes)}`"
            role="checkbox"
            :aria-checked="ariaChecked(domain.codes)"
            :aria-label="t(`${KEY}.grantDomain`, { area: domainName(domain.key) })"
            :disabled="readOnly"
            @click="setMany(domain.codes, stateOf(domain.codes) !== 'all')"
          >
            <i :class="triIcon(domain.codes)" aria-hidden="true"></i>
          </button>

          <button
            type="button"
            class="pd__toggle"
            :aria-expanded="isOpen(domain.key) ? 'true' : 'false'"
            :aria-controls="`pd-${uid}-${domain.key}`"
            @click="toggleOpen(domain.key)"
          >
            <span class="pd__icon"><i :class="domain.icon" aria-hidden="true"></i></span>
            <span class="pd__text">
              <span class="pd__name">{{ domainName(domain.key) }}</span>
              <span class="pd__hint">{{ domainHint(domain.key) }}</span>
            </span>
            <span class="pd__tally">
              <span class="pd__nums">{{ grantedIn(domain.codes) }}/{{ domain.codes.length }}</span>
              <span class="pd__meter" aria-hidden="true">
                <span
                  :style="{ '--w': `${(grantedIn(domain.codes) / domain.codes.length) * 100}%` }"
                ></span>
              </span>
            </span>
            <i class="bi bi-chevron-down pd__chev" aria-hidden="true"></i>
          </button>
        </div>

        <!-- Collapsed sections stay out of the tab order. -->
        <div :id="`pd-${uid}-${domain.key}`" class="pd__body" :inert="!isOpen(domain.key)">
          <div class="pd__inner">
            <div v-for="resource in resources" :key="resource.key" class="pr">
              <button
                type="button"
                class="tri tri--sm"
                :class="`is-${stateOf(resource.codes)}`"
                role="checkbox"
                :aria-checked="ariaChecked(resource.codes)"
                :aria-label="t(`${KEY}.grantResource`, { resource: resourceName(resource) })"
                :disabled="readOnly"
                @click="setMany(resource.codes, stateOf(resource.codes) !== 'all')"
              >
                <i :class="triIcon(resource.codes)" aria-hidden="true"></i>
              </button>
              <span class="pr__icon"><i :class="resource.icon" aria-hidden="true"></i></span>
              <div class="pr__text">
                <span class="pr__name">{{ resourceName(resource) }}</span>
                <span v-if="resourceHint(resource)" class="pr__hint">{{
                  resourceHint(resource)
                }}</span>
              </div>
              <div class="pr__actions">
                <button
                  v-for="item in resource.actions"
                  :key="item.code"
                  type="button"
                  class="pill"
                  :class="{
                    'is-on': selected.has(item.code),
                    'is-locked': locked.has(item.code),
                    'is-sensitive': item.sensitive,
                  }"
                  :aria-pressed="selected.has(item.code) ? 'true' : 'false'"
                  :disabled="readOnly || locked.has(item.code)"
                  :title="titleOf(item)"
                  @click="toggle(item.code)"
                >
                  <i
                    :class="locked.has(item.code) ? 'bi bi-lock-fill' : actionIcon(item.action)"
                    aria-hidden="true"
                  ></i>
                  {{ actionName(item.action, resource) }}
                  <i
                    v-if="item.sensitive"
                    class="bi bi-shield-exclamation pill__sensitive"
                    aria-hidden="true"
                  ></i>
                </button>
              </div>
            </div>
          </div>
        </div>
      </section>
    </div>

    <p v-else class="pe__empty">
      <i class="bi bi-search" aria-hidden="true"></i>
      {{ t(`${KEY}.noMatch`) }}
    </p>
  </div>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { actionIcon, setCodes, toggleCode } from '@/features/roles/lib/permissionCatalog'
import { useCatalogLabels } from '@/features/roles/lib/useCatalogLabels'

const KEY = 'pages.rolesManagement.editor.permissions'

const props = defineProps({
  catalog: { type: Object, required: true },
  modelValue: { type: Array, required: true },
  /** Codes that cannot be switched off (see MANAGEMENT_CODES). */
  locked: { type: Object, default: () => new Set() },
  readOnly: { type: Boolean, default: false },
  color: { type: String, required: true },
  /** Roles whose permissions can be copied: [{ id, name, permissions: string[] }]. */
  presets: { type: Array, default: () => [] },
})

const emit = defineEmits(['update:modelValue'])

const { t, locale } = useI18n()
const { domainName, domainHint, resourceName, resourceHint, actionName } = useCatalogLabels()

/** What a permission lets one do, in its whole name; and why it cannot be switched off, or that it asks who one is. */
function titleOf(item) {
  if (props.locked.has(item.code)) return t(`${KEY}.locked`)
  const name = item.names[locale.value === 'ar' ? 'ar' : 'en'] || item.code
  return item.sensitive ? `${name} · ${t(`${KEY}.sensitive`)}` : name
}
const uid = Math.random().toString(36).slice(2, 8)

const selected = computed(() => new Set(props.modelValue))

function commit(next) {
  emit('update:modelValue', [...next])
}

function toggle(code) {
  commit(toggleCode(selected.value, code, !selected.value.has(code), props.catalog, props.locked))
}

function setMany(codes, on) {
  commit(setCodes(selected.value, codes, on, props.locked))
}

function setAll(on) {
  setMany(props.catalog.codes, on)
}

function applyPreset(event) {
  const preset = props.presets.find((item) => item.id === event.target.value)
  event.target.value = ''
  if (preset)
    commit(new Set(preset.permissions.filter((code) => props.catalog.codes.includes(code))))
}

/* ---- Tri-state checkboxes ------------------------------------------------------- */

function grantedIn(codes) {
  return codes.reduce((count, code) => count + (selected.value.has(code) ? 1 : 0), 0)
}

function stateOf(codes) {
  const count = grantedIn(codes)
  if (!count) return 'none'
  return count === codes.length ? 'all' : 'some'
}

function ariaChecked(codes) {
  return { all: 'true', some: 'mixed', none: 'false' }[stateOf(codes)]
}

function triIcon(codes) {
  return { all: 'bi bi-check-lg', some: 'bi bi-dash-lg', none: '' }[stateOf(codes)]
}

/* ---- Search and open sections ---------------------------------------------------- */

const search = ref('')
const query = computed(() => search.value.trim().toLowerCase())

// Areas the role already uses start open; a role with nothing yet opens the first.
const initiallyOpen = props.catalog.domains
  .filter((domain) => domain.codes.some((code) => selected.value.has(code)))
  .map((domain) => domain.key)
const expanded = ref(
  new Set(
    initiallyOpen.length ? initiallyOpen : props.catalog.domains.slice(0, 1).map((d) => d.key),
  ),
)

function matches(domain, resource) {
  if (!query.value) return true
  return [
    domainName(domain.key),
    resourceName(resource),
    resourceHint(resource),
    ...resource.actions.map((item) => actionName(item.action, resource)),
    ...resource.codes,
  ].some((value) => value.toLowerCase().includes(query.value))
}

const visibleDomains = computed(() =>
  props.catalog.domains
    .map((domain) => ({
      domain,
      resources: domain.resources.filter((resource) => matches(domain, resource)),
    }))
    .filter((entry) => entry.resources.length),
)

function isOpen(key) {
  // While searching every match is shown.
  return Boolean(query.value) || expanded.value.has(key)
}

function toggleOpen(key) {
  const next = new Set(expanded.value)
  if (next.has(key)) next.delete(key)
  else next.add(key)
  expanded.value = next
}

function expandAll() {
  expanded.value = new Set(props.catalog.domains.map((domain) => domain.key))
}

function collapseAll() {
  search.value = ''
  expanded.value = new Set()
}
</script>

<style scoped>
.pe {
  display: grid;
  gap: 12px;
}

/* ---- Bar -------------------------------------------------------------------------- */

.pe__bar {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
}

.pe__search {
  position: relative;
  display: flex;
  align-items: center;
  flex: 1 1 240px;
  height: 42px;
  border-radius: 12px;
  background: var(--ot-surface);
  border: 1px solid var(--ot-border-strong);
  box-shadow: var(--ot-shadow-xs);
  transition:
    border-color var(--ot-d-base) var(--ot-ease),
    box-shadow var(--ot-d-base) var(--ot-ease);
}

.pe__search:focus-within {
  border-color: var(--ot-brand-500);
  box-shadow: var(--ot-ring);
}

.pe__search > i {
  width: 40px;
  text-align: center;
  color: var(--ot-text-faint);
}

.pe__search input {
  flex: 1;
  min-width: 0;
  height: 100%;
  border: none;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
  outline: none;
}

.pe__search input::-webkit-search-cancel-button {
  display: none;
}

.pe__clear {
  display: grid;
  place-items: center;
  width: 34px;
  height: 100%;
  border: none;
  background: transparent;
  color: var(--ot-text-faint);
  cursor: pointer;
}

.pe__clear:hover {
  color: var(--ot-text);
}

.pe__preset {
  position: relative;
  display: flex;
  align-items: center;
  height: 42px;
  border-radius: 12px;
  background: color-mix(in srgb, var(--role) 8%, var(--ot-surface));
  border: 1px solid color-mix(in srgb, var(--role) 28%, var(--ot-border));
  color: color-mix(in srgb, var(--role) 85%, #000);
  transition: border-color var(--ot-d-base) var(--ot-ease);
}

.pe__preset:focus-within {
  box-shadow: 0 0 0 4px color-mix(in srgb, var(--role) 18%, transparent);
}

.pe__preset > i:first-child {
  position: absolute;
  inset-inline-start: 13px;
  pointer-events: none;
}

.pe__preset select {
  height: 100%;
  padding-inline: 38px 34px;
  border: none;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: inherit;
  appearance: none;
  cursor: pointer;
  outline: none;
}

.pe__preset-chev {
  position: absolute;
  inset-inline-end: 12px;
  font-size: 11px;
  pointer-events: none;
}

/* ---- Summary --------------------------------------------------------------------- */

.pe__summary {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px 16px;
}

.pe__count {
  display: inline-flex;
  align-items: baseline;
  gap: 6px;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
  font-weight: 600;
}

.pe__count strong {
  font-size: var(--ot-t-lg);
  font-weight: 700;
  color: var(--role);
  font-variant-numeric: tabular-nums;
}

.pe__meter,
.pd__meter {
  position: relative;
  height: 6px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--role) 12%, var(--ot-surface-3));
  overflow: hidden;
}

.pe__meter {
  flex: 1 1 120px;
  min-width: 80px;
}

.pe__meter span,
.pd__meter span {
  position: absolute;
  inset-block: 0;
  inset-inline-start: 0;
  width: var(--w);
  border-radius: inherit;
  background: linear-gradient(90deg, color-mix(in srgb, var(--role) 70%, #fff), var(--role));
  transition: width var(--ot-d-slow) var(--ot-ease-out);
}

.pd__meter span {
  background: var(--tone);
}

.pe__links {
  display: flex;
  align-items: center;
  gap: 2px;
}

.pe__link {
  height: 30px;
  padding: 0 10px;
  border: none;
  border-radius: 8px;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.pe__link:hover {
  background: var(--ot-surface-3);
  color: var(--ot-text);
}

.pe__link:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.pe__sep {
  width: 1px;
  height: 16px;
  margin-inline: 4px;
  background: var(--ot-border);
}

.pe__note {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

/* ---- Domains: one bordered list, sections divided by hairlines ------------------------ */

.pe__domains {
  border-radius: var(--ot-r-md);
  border: 1px solid var(--ot-border);
  background: var(--ot-surface);
  overflow: hidden;
}

.pd {
  border-top: 1px solid var(--ot-border-soft);
  animation: ot-settle 460ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--d) * 40ms);
}

.pd:first-child {
  border-top: none;
}

.pd__head {
  display: flex;
  align-items: center;
  gap: 4px;
  padding-inline-start: 14px;
  transition: background var(--ot-d-fast) var(--ot-ease);
}

.pd.is-open .pd__head {
  background: var(--ot-surface-2);
}

.pd__toggle {
  display: flex;
  align-items: center;
  gap: 12px;
  flex: 1;
  min-width: 0;
  padding: 12px 16px 12px 8px;
  padding-inline: 8px 16px;
  border: none;
  background: transparent;
  font: inherit;
  text-align: start;
  cursor: pointer;
}

.pd__toggle:focus-visible {
  outline: none;
  box-shadow: inset var(--ot-ring);
}

.pd__icon {
  display: grid;
  place-items: center;
  flex-shrink: 0;
  width: 36px;
  height: 36px;
  border-radius: 11px;
  background: color-mix(in srgb, var(--tone) 13%, transparent);
  color: var(--tone);
  font-size: 16px;
  transition: transform var(--ot-d-base) var(--ot-ease-spring);
}

.pd__toggle:hover .pd__icon {
  transform: rotate(-6deg) scale(1.06);
}

.pd__text {
  display: grid;
  gap: 1px;
  flex: 1;
  min-width: 0;
}

.pd__name {
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
}

.pd__hint {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.pd__tally {
  display: grid;
  justify-items: end;
  gap: 5px;
  flex-shrink: 0;
  width: 72px;
}

.pd__nums {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  font-variant-numeric: tabular-nums;
}

.pd__meter {
  width: 100%;
  height: 4px;
  background: color-mix(in srgb, var(--tone) 13%, var(--ot-surface-3));
}

.pd__chev {
  flex-shrink: 0;
  color: var(--ot-text-faint);
  font-size: 12px;
  transition: transform var(--ot-d-base) var(--ot-ease-spring);
}

.pd.is-open .pd__chev {
  transform: rotate(180deg);
}

/* Opens to its natural height. */
.pd__body {
  display: grid;
  grid-template-rows: 0fr;
  transition: grid-template-rows var(--ot-d-slow) var(--ot-ease-out);
}

.pd.is-open .pd__body {
  grid-template-rows: 1fr;
}

.pd__inner {
  min-height: 0;
  overflow: hidden;
}

/* ---- Resource rows ---------------------------------------------------------------- */

.pr {
  display: grid;
  grid-template-columns: auto auto minmax(0, 1fr) auto;
  align-items: center;
  gap: 12px;
  padding: 12px 18px 12px 14px;
  padding-inline: 14px 18px;
  border-top: 1px solid var(--ot-border-soft);
}

.pr__icon {
  display: grid;
  place-items: center;
  width: 30px;
  height: 30px;
  border-radius: 9px;
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
  font-size: 14px;
}

.pr__text {
  display: grid;
  gap: 1px;
  min-width: 0;
}

.pr__name {
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
}

.pr__hint {
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-snug);
  color: var(--ot-text-faint);
}

.pr__actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 6px;
  max-width: 360px;
}

/* ---- Action pills ---------------------------------------------------------------- */

.pill {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 30px;
  padding: 0 11px;
  border-radius: var(--ot-r-pill);
  border: 1px solid var(--ot-border-strong);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  white-space: nowrap;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    border-color var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.pill i {
  font-size: 12px;
}

.pill:hover:not(:disabled) {
  border-color: color-mix(in srgb, var(--role) 45%, var(--ot-border-strong));
  color: color-mix(in srgb, var(--role) 85%, #000);
  transform: translateY(-1px);
}

.pill:active:not(:disabled) {
  transform: scale(0.95);
}

.pill.is-on {
  border-color: transparent;
  background: linear-gradient(135deg, color-mix(in srgb, var(--role) 82%, #fff), var(--role));
  color: #fff;
  box-shadow: 0 6px 14px -8px color-mix(in srgb, var(--role) 90%, transparent);
  animation: pop 360ms var(--ot-ease-spring);
}

.pill.is-on:hover:not(:disabled) {
  color: #fff;
}

@keyframes pop {
  50% {
    transform: scale(1.08);
  }
}

.pill:disabled {
  cursor: default;
}

.pill.is-locked {
  cursor: not-allowed;
}

.pill:disabled:not(.is-on) {
  opacity: 0.55;
}

.pill:focus-visible {
  outline: none;
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--role) 30%, transparent);
}

/* ---- Tri-state checkbox --------------------------------------------------------------- */

.tri {
  display: grid;
  place-items: center;
  flex-shrink: 0;
  width: 22px;
  height: 22px;
  padding: 0;
  border-radius: 7px;
  border: 1.5px solid var(--ot-border-strong);
  background: var(--ot-surface);
  color: #fff;
  font-size: 14px;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    border-color var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.tri--sm {
  width: 20px;
  height: 20px;
  border-radius: 6px;
}

.tri:hover:not(:disabled) {
  border-color: var(--role);
  transform: scale(1.08);
}

.tri.is-all,
.tri.is-some {
  border-color: transparent;
  background: var(--role);
}

.tri.is-some {
  background: color-mix(in srgb, var(--role) 55%, #fff);
}

.tri:disabled {
  cursor: default;
  opacity: 0.7;
}

.tri:focus-visible {
  outline: none;
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--role) 30%, transparent);
}

.pe__empty {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 10px;
  margin: 0;
  padding: 36px 16px;
  border-radius: var(--ot-r-md);
  border: 1px dashed var(--ot-border-strong);
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text-muted);
}

@media (max-width: 640px) {
  .pr {
    grid-template-columns: auto auto minmax(0, 1fr);
  }

  .pr__actions {
    grid-column: 1 / -1;
    justify-content: flex-start;
    max-width: none;
    padding-inline-start: 32px;
  }

  .pd__hint {
    display: none;
  }

  .pd__tally {
    width: 52px;
  }
}

.pill__sensitive {
  font-size: 11px;
  color: var(--ot-warning);
}

.pill.is-sensitive.is-on .pill__sensitive {
  color: inherit;
  opacity: 0.85;
}
</style>
