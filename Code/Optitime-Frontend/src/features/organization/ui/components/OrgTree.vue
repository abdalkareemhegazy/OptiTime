<template>
  <section class="tree" :aria-label="t(`${KEY}.tree.title`)">
    <header class="tree__bar">
      <div class="tree__intro">
        <h2 class="tree__title">{{ t(`${KEY}.tree.title`) }}</h2>
        <p class="tree__hint">{{ t(`${KEY}.tree.hint`) }}</p>
      </div>

      <div class="tree__tools">
        <button
          type="button"
          class="tool"
          :aria-label="t(`${KEY}.tree.collapseAll`)"
          :title="t(`${KEY}.tree.collapseAll`)"
          @click="collapseAll"
        >
          <i class="bi bi-chevron-contract" aria-hidden="true"></i>
        </button>
        <button
          type="button"
          class="tool"
          :aria-label="t(`${KEY}.tree.expandAll`)"
          :title="t(`${KEY}.tree.expandAll`)"
          @click="expandAll"
        >
          <i class="bi bi-chevron-expand" aria-hidden="true"></i>
        </button>
        <span class="tool__sep" aria-hidden="true"></span>
        <button
          type="button"
          class="tool"
          :aria-label="t(`${KEY}.tree.zoomOut`)"
          :title="t(`${KEY}.tree.zoomOut`)"
          :disabled="zoom <= ZOOM_MIN"
          @click="setZoom(zoom - ZOOM_STEP)"
        >
          <i class="bi bi-zoom-out" aria-hidden="true"></i>
        </button>
        <button
          type="button"
          class="tool tool--value"
          :title="t(`${KEY}.tree.resetZoom`)"
          @click="setZoom(1)"
        >
          {{ Math.round(zoom * 100) }}%
        </button>
        <button
          type="button"
          class="tool"
          :aria-label="t(`${KEY}.tree.zoomIn`)"
          :title="t(`${KEY}.tree.zoomIn`)"
          :disabled="zoom >= ZOOM_MAX"
          @click="setZoom(zoom + ZOOM_STEP)"
        >
          <i class="bi bi-zoom-in" aria-hidden="true"></i>
        </button>
      </div>
    </header>

    <div class="tree__scroll">
      <div class="tree__canvas" :style="{ '--zoom': zoom }">
        <!-- The institution the whole structure hangs from -->
        <div class="node node--root">
          <span class="node__crest" aria-hidden="true"><i class="bi bi-buildings-fill"></i></span>
          <div class="node__text">
            <span class="node__name">{{ t(`${KEY}.tree.institution`) }}</span>
            <span class="node__meta">
              {{ t(`${KEY}.metrics.faculties`) }} {{ totals.faculties }} ·
              {{ t(`${KEY}.metrics.departments`) }} {{ totals.departments }}
            </span>
          </div>
        </div>

        <ul v-if="views.length" class="branch">
          <li
            v-for="(faculty, index) in views"
            :key="faculty.id"
            :style="{ '--i': Math.min(index, 12) }"
          >
            <div
              class="node node--faculty"
              :class="{ 'is-inactive': !faculty.isActive }"
              :style="{ '--tone': faculty.color }"
            >
              <button type="button" class="node__open" @click="$emit('open-faculty', faculty)">
                <OrgEmblem
                  :color="faculty.color"
                  fallback-icon="bi bi-bank"
                  :icon="faculty.icon"
                  :initials="faculty.initials"
                  :muted="!faculty.isActive"
                />
                <span class="node__text">
                  <span class="node__name">{{ faculty.name }}</span>
                  <span class="node__meta">
                    <code dir="ltr">{{ faculty.code }}</code>
                    <span>· {{ t(`${KEY}.metrics.courses`) }} {{ faculty.courses }}</span>
                    <span>· {{ t(`${KEY}.metrics.members`) }} {{ faculty.members }}</span>
                  </span>
                </span>
              </button>

              <button
                v-if="faculty.departments.length"
                type="button"
                class="node__toggle"
                :class="{ 'is-open': isOpen(faculty.id) }"
                :aria-expanded="isOpen(faculty.id) ? 'true' : 'false'"
                :aria-label="t(`${KEY}.tree.toggle`, { name: faculty.name })"
                @click="toggle(faculty.id)"
              >
                <i class="bi bi-chevron-down" aria-hidden="true"></i>
                <span class="node__count">{{ faculty.departments.length }}</span>
              </button>
            </div>

            <ul v-if="faculty.departments.length && isOpen(faculty.id)" class="branch">
              <li v-for="department in faculty.departments" :key="department.id">
                <button
                  type="button"
                  class="node node--dept"
                  :class="{ 'is-inactive': !department.isActive }"
                  :style="{ '--tone': faculty.color }"
                  @click="$emit('open-department', department)"
                >
                  <OrgEmblem
                    :color="faculty.color"
                    fallback-icon="bi bi-diagram-2"
                    :icon="department.icon"
                    :initials="department.initials"
                    :muted="!department.isActive"
                    size="sm"
                  />
                  <span class="node__text">
                    <span class="node__name">{{ department.name }}</span>
                    <span class="node__meta">
                      <code dir="ltr">{{ department.code }}</code>
                      <span>· {{ department.courses }} / {{ department.members }}</span>
                    </span>
                  </span>
                </button>
              </li>

              <li v-if="canCreateDepartment">
                <button
                  type="button"
                  class="node node--add"
                  @click="$emit('add-department', faculty)"
                >
                  <i class="bi bi-plus-lg" aria-hidden="true"></i>
                  {{ t(`${KEY}.actions.newDepartment`) }}
                </button>
              </li>
            </ul>
          </li>
        </ul>

        <p v-else class="tree__empty">
          <i class="bi bi-diagram-3" aria-hidden="true"></i>
          {{ t(`${KEY}.tree.empty`) }}
        </p>
      </div>
    </div>
  </section>
</template>

<script setup>
import { ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import OrgEmblem from '@/features/organization/ui/components/OrgEmblem.vue'

const KEY = 'pages.organization'
const ZOOM_MIN = 0.6
const ZOOM_MAX = 1.3
const ZOOM_STEP = 0.1

const props = defineProps({
  views: { type: Array, required: true },
  totals: { type: Object, required: true },
  canCreateDepartment: { type: Boolean, default: false },
  /** Opened with this faculty already expanded and scrolled to. */
  focusId: { type: String, default: '' },
})

defineEmits(['open-faculty', 'open-department', 'add-department'])

const { t } = useI18n()

// Faculties start expanded; collapsing is for large structures.
const collapsed = ref(new Set())
const zoom = ref(1)

function isOpen(id) {
  return !collapsed.value.has(id)
}

function toggle(id) {
  const next = new Set(collapsed.value)
  if (next.has(id)) next.delete(id)
  else next.add(id)
  collapsed.value = next
}

function collapseAll() {
  collapsed.value = new Set(props.views.map((faculty) => faculty.id))
}

function expandAll() {
  collapsed.value = new Set()
}

function setZoom(value) {
  zoom.value = Math.min(ZOOM_MAX, Math.max(ZOOM_MIN, Math.round(value * 10) / 10))
}

// Arriving from a card's "show all" opens that faculty.
watch(
  () => props.focusId,
  (id) => {
    if (!id) return
    const next = new Set(collapsed.value)
    next.delete(id)
    collapsed.value = next
  },
  { immediate: true },
)
</script>

<style scoped>
.tree {
  --line: var(--ot-border-strong);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  box-shadow: var(--ot-shadow-sm);
  overflow: hidden;
  animation: tree-in 560ms var(--ot-ease-out) backwards;
}

@keyframes tree-in {
  from {
    opacity: 0;
    transform: translateY(12px);
  }
}

.tree__bar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 12px 20px;
  padding: 16px 22px;
  border-bottom: 1px solid var(--ot-border-soft);
}

.tree__title {
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 800;
  letter-spacing: -0.02em;
  color: var(--ot-text);
}

.tree__hint {
  margin: 3px 0 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.tree__tools {
  display: flex;
  align-items: center;
  gap: 4px;
  padding: 4px;
  border-radius: 12px;
  background: var(--ot-surface-2);
  border: 1px solid var(--ot-border);
}

.tool {
  display: grid;
  place-items: center;
  min-width: 30px;
  height: 30px;
  padding: 0 8px;
  border: none;
  border-radius: 8px;
  background: transparent;
  color: var(--ot-text-muted);
  font: inherit;
  font-size: 13px;
  font-weight: 700;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.tool:hover:not(:disabled) {
  background: var(--ot-surface);
  color: var(--ot-text);
}

.tool:disabled {
  opacity: 0.4;
  cursor: not-allowed;
}

.tool:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.tool--value {
  font-size: var(--ot-t-xs);
  font-variant-numeric: tabular-nums;
}

.tool__sep {
  width: 1px;
  height: 18px;
  margin-inline: 3px;
  background: var(--ot-border);
}

/* ---- Canvas ------------------------------------------------------------------- */

.tree__scroll {
  overflow: auto;
  padding: 26px 22px 34px;
  scrollbar-width: thin;
  scrollbar-color: var(--ot-border-strong) transparent;
}

.tree__canvas {
  display: flex;
  flex-direction: column;
  align-items: center;
  min-width: max-content;
  margin-inline: auto;
  transform: scale(var(--zoom));
  transform-origin: top center;
  transition: transform var(--ot-d-base) var(--ot-ease-out);
}

/* ---- Branches and their connectors ---------------------------------------------- */

.branch {
  position: relative;
  display: flex;
  justify-content: center;
  margin: 0;
  padding: 28px 0 0;
  list-style: none;
}

/* The stem that drops from a node into its children. */
.branch::before {
  content: '';
  position: absolute;
  top: 0;
  inset-inline-start: 50%;
  width: 0;
  height: 28px;
  border-inline-start: 2px solid var(--line);
}

.branch > li {
  position: relative;
  padding: 28px 9px 0;
  animation: node-in 520ms var(--ot-ease-out) backwards;
  animation-delay: calc(120ms + var(--i, 0) * 60ms);
}

@keyframes node-in {
  from {
    opacity: 0;
    transform: translateY(10px);
  }
}

/* Two halves of the bar that joins the siblings. */
.branch > li::before,
.branch > li::after {
  content: '';
  position: absolute;
  top: 0;
  width: 50%;
  height: 28px;
  border-top: 2px solid var(--line);
}

.branch > li::before {
  inset-inline-end: 50%;
}

.branch > li::after {
  inset-inline-start: 50%;
  border-inline-start: 2px solid var(--line);
}

.branch > li:first-child::before,
.branch > li:last-child::after {
  border: 0 none;
}

.branch > li:last-child::before {
  border-inline-end: 2px solid var(--line);
  border-start-end-radius: 8px;
}

.branch > li:first-child::after {
  border-start-start-radius: 8px;
}

/* A single child needs no bar, only the stem above it. */
.branch > li:only-child {
  padding-top: 0;
}

.branch > li:only-child::before,
.branch > li:only-child::after {
  display: none;
}

/* ---- Nodes ---------------------------------------------------------------------- */

.node {
  position: relative;
  display: flex;
  align-items: center;
  gap: 12px;
  width: max-content;
  max-width: 300px;
  margin-inline: auto;
  padding: 12px 14px;
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  box-shadow: var(--ot-shadow-xs);
  text-align: start;
  transition:
    transform var(--ot-d-base) var(--ot-ease-spring),
    box-shadow var(--ot-d-base) var(--ot-ease),
    border-color var(--ot-d-base) var(--ot-ease);
}

.node__text {
  display: grid;
  gap: 2px;
  min-width: 0;
}

.node__name {
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.node__meta {
  display: flex;
  flex-wrap: wrap;
  gap: 5px;
  font-size: 0.68rem;
  font-weight: 600;
  color: var(--ot-text-faint);
  white-space: nowrap;
}

.node__meta code {
  color: var(--ot-text-muted);
  font-weight: 700;
}

/* Root */
.node--root {
  padding: 14px 20px;
  border: none;
  background: linear-gradient(135deg, #1e1b6b, var(--ot-brand-600) 55%, #7c3aed);
  color: #fff;
  box-shadow: var(--ot-shadow-md);
}

.node--root .node__name {
  font-size: var(--ot-t-md);
  color: #fff;
}

.node--root .node__meta {
  color: rgba(255, 255, 255, 0.76);
}

.node__crest {
  display: grid;
  place-items: center;
  width: 42px;
  height: 42px;
  border-radius: 13px;
  background: rgba(255, 255, 255, 0.16);
  font-size: 19px;
}

/* Faculty */
.node--faculty {
  padding-inline-end: 8px;
  border-top: 3px solid var(--tone);
}

.node--faculty:hover {
  transform: translateY(-2px);
  border-color: color-mix(in srgb, var(--tone) 40%, var(--ot-border));
  box-shadow: var(--ot-shadow-md);
}

.node__open {
  display: flex;
  align-items: center;
  gap: 12px;
  min-width: 0;
  padding: 0;
  border: none;
  background: none;
  font: inherit;
  text-align: start;
  cursor: pointer;
}

.node__open::after {
  content: '';
  position: absolute;
  inset: 0;
  border-radius: inherit;
}

.node__open:focus-visible {
  outline: none;
}

.node--faculty:has(.node__open:focus-visible) {
  box-shadow: var(--ot-ring);
}

.node__toggle {
  position: relative;
  z-index: 1;
  display: inline-flex;
  align-items: center;
  gap: 4px;
  height: 28px;
  padding: 0 8px;
  margin-inline-start: auto;
  border: none;
  border-radius: 9px;
  background: color-mix(in srgb, var(--tone) 10%, transparent);
  color: color-mix(in srgb, var(--tone) 80%, #000);
  font: inherit;
  font-size: 0.68rem;
  font-weight: 800;
  cursor: pointer;
  transition: background var(--ot-d-fast) var(--ot-ease);
}

.node__toggle:hover {
  background: color-mix(in srgb, var(--tone) 18%, transparent);
}

.node__toggle:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.node__toggle i {
  font-size: 11px;
  transition: transform var(--ot-d-base) var(--ot-ease-spring);
}

.node__toggle:not(.is-open) i {
  transform: rotate(-90deg);
}

html[dir='rtl'] .node__toggle:not(.is-open) i {
  transform: rotate(90deg);
}

/* Department */
.node--dept {
  padding: 9px 12px;
  background: var(--ot-surface-2);
  cursor: pointer;
}

.node--dept:hover {
  transform: translateY(-2px);
  background: var(--ot-surface);
  border-color: color-mix(in srgb, var(--tone) 32%, var(--ot-border));
  box-shadow: var(--ot-shadow-sm);
}

.node--dept:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.node.is-inactive {
  opacity: 0.62;
}

.node.is-inactive .node__name {
  text-decoration: line-through solid color-mix(in srgb, var(--ot-text-faint) 60%, transparent);
}

/* Add */
.node--add {
  gap: 8px;
  padding: 9px 14px;
  border: 1.5px dashed var(--ot-border-strong);
  background: transparent;
  color: var(--ot-text-muted);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 800;
  cursor: pointer;
}

.node--add:hover {
  border-color: var(--ot-brand-400);
  color: var(--ot-brand-700);
  transform: translateY(-2px);
}

.node--add:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.tree__empty {
  display: flex;
  align-items: center;
  gap: 10px;
  margin: 32px 0 0;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text-muted);
}

@media (max-width: 720px) {
  .tree__bar {
    padding: 14px 16px;
  }

  .tree__scroll {
    padding: 20px 14px 26px;
  }

  .node {
    max-width: 230px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .branch > li {
    animation: none;
  }
}
</style>
