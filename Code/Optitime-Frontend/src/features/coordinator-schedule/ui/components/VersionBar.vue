<template>
  <section class="vb" :class="`is-${version?.status ?? 'none'}`">
    <div class="vb__row">
      <span class="vb__icon" aria-hidden="true">
        <i :class="version ? STATUS_ICONS[version.status] : 'bi bi-layers'"></i>
      </span>

      <div class="vb__who">
        <span class="vb__eyebrow">{{ t(`${BASE}.label`) }}</span>
        <label v-if="version && versions.length > 1" class="vb__pick">
          <span class="ot-visually-hidden">{{ t(`${BASE}.pick`) }}</span>
          <select
            :value="version.id"
            :aria-label="t(`${BASE}.pick`)"
            :disabled="busy"
            @change="pick('switch', $event, version.id)"
          >
            <optgroup v-for="group in groups" :key="group.key" :label="group.label">
              <option v-for="item in group.versions" :key="item.id" :value="item.id">
                {{ optionLabel(item) }}
              </option>
            </optgroup>
          </select>
          <i class="bi bi-chevron-down vb__chev" aria-hidden="true"></i>
        </label>
        <strong v-else-if="version" class="vb__name">{{ versionLabel(version) }}</strong>
        <strong v-else class="vb__name">{{ t(`${BASE}.noneTitle`) }}</strong>
      </div>

      <!-- The term the board builds (Phase 6, step 6): the one planned, not only the one running. -->
      <label v-if="terms.length > 1" class="vb__term">
        <i class="bi bi-calendar3" aria-hidden="true"></i>
        <span class="vb__term-label">{{ t(`${BASE}.term`) }}</span>
        <select
          :value="semesterId"
          :aria-label="t(`${BASE}.pickTerm`)"
          :disabled="busy || termLocked"
          @change="pick('term', $event, semesterId)"
        >
          <option v-for="term in terms" :key="term.id" :value="term.id">
            {{ termLabel(term) }}
          </option>
        </select>
        <i class="bi bi-chevron-down vb__chev" aria-hidden="true"></i>
      </label>

      <div v-if="version" class="vb__chips">
        <VersionStatus :status="version.status" hint />
        <span class="vb__chip">
          <i class="bi bi-diagram-3" aria-hidden="true"></i>{{ scopeLabel(version, locale) }}
        </span>
        <span class="vb__chip">
          <i :class="SOURCE_ICONS[version.source]" aria-hidden="true"></i>
          {{ t(`${VKEY}.sources.${version.source}`) }}
        </span>
        <span v-if="version.in_force" class="vb__chip is-force">
          <i class="bi bi-broadcast-pin" aria-hidden="true"></i>{{ t(`${VKEY}.inForce`) }}
        </span>
      </div>

      <div class="vb__actions">
        <button
          v-if="version"
          type="button"
          class="vb__btn"
          :class="{ 'is-hot': version.open_comments }"
          @click="$emit('comments')"
        >
          <i class="bi bi-chat-left-text" aria-hidden="true"></i>
          <span>{{ t(`${BASE}.comments`) }}</span>
          <span v-if="version.open_comments" class="vb__count">{{ version.open_comments }}</span>
        </button>
        <button
          v-if="canCreate"
          type="button"
          class="vb__btn"
          :disabled="busy"
          @click="$emit('new', false)"
        >
          <i class="bi bi-file-earmark-plus" aria-hidden="true"></i>
          <span>{{ t(`${BASE}.newEmpty`) }}</span>
        </button>
        <button
          v-if="version?.can?.clone && version.lectures_count"
          type="button"
          class="vb__btn"
          :disabled="busy"
          @click="$emit('new', true)"
        >
          <i class="bi bi-files" aria-hidden="true"></i>
          <span>{{ t(`${BASE}.copy`) }}</span>
        </button>
        <RouterLink class="vb__btn" :to="versionsRoute">
          <i class="bi bi-layers" aria-hidden="true"></i>
          <span>{{ t(`${BASE}.all`) }}</span>
        </RouterLink>
      </div>
    </div>

    <transition name="swap">
      <p v-if="banner" class="vb__banner" :class="`is-${banner.tone}`" role="status">
        <i :class="banner.icon" aria-hidden="true"></i>
        <span class="vb__banner-text">{{ banner.text }}</span>
        <button
          v-if="banner.action"
          type="button"
          class="vb__banner-act"
          :disabled="busy"
          @click="$emit(banner.action.event, ...(banner.action.args ?? []))"
        >
          <i :class="banner.action.icon" aria-hidden="true"></i>
          {{ banner.action.label }}
        </button>
      </p>
    </transition>
  </section>
</template>

<script setup>
/**
 * The version of the term's timetable on the board (Phase 6, step 5): its
 * name, status, scope and how it was made; the term's other versions to move
 * to; a new draft, empty or copied from this one; its comments; and what its
 * status means for the board — waiting for academic affairs, returned with
 * comments, approved, published — with the step that goes with it.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink } from 'vue-router'
import {
  KEY as VKEY,
  scopeLabel,
  SOURCE_ICONS,
  STATUS_ICONS,
  versionLabel,
} from '@/features/schedule-versions/lib/versions'
import VersionStatus from '@/features/schedule-versions/ui/components/VersionStatus.vue'
import { countKey } from '@/lib/countKey'
import { localName } from '@/lib/names'

const props = defineProps({
  /** The version on the board, or null before the term has one. */
  version: { type: Object, default: null },
  /** The term's versions the person can see. */
  versions: { type: Array, default: () => [] },
  /** A new version may be made. */
  canCreate: { type: Boolean, default: false },
  /** The person may change this version's lectures. */
  editable: { type: Boolean, default: false },
  busy: { type: Boolean, default: false },
  semesterId: { type: String, default: '' },
  /** The terms a timetable is built for (Phase 6, step 6), to move the board to another. */
  terms: { type: Array, default: () => [] },
  /** The term cannot change now (a generation is running for this one). */
  termLocked: { type: Boolean, default: false },
})

const emit = defineEmits(['switch', 'new', 'comments', 'withdraw', 'term'])

/**
 * A choice in a picker is asked for, not made: the picker shows what is on
 * the board until the board has moved, so a move refused (unsaved changes
 * kept) leaves it showing the truth.
 */
function pick(event, domEvent, current) {
  const value = domEvent.target.value
  domEvent.target.value = current
  emit(event, value)
}

const BASE = 'pages.coordinatorWeeklySchedule.version'
const { t, locale } = useI18n()

const versionsRoute = computed(() => ({
  name: 'timetable-versions',
  query: props.semesterId ? { semester: props.semesterId } : {},
}))

/** The switcher's options, by scope: the whole institution first, then each faculty. */
const groups = computed(() => {
  const byScope = new Map()
  for (const item of props.versions) {
    const key = item.faculty?.id ?? 'whole'
    if (!byScope.has(key)) {
      byScope.set(key, {
        key,
        label: item.faculty ? localName(item.faculty) : t(`${VKEY}.wholeInstitution`),
        versions: [],
      })
    }
    byScope.get(key).versions.push(item)
  }
  return [...byScope.values()].sort((a, b) => (a.key === 'whole' ? -1 : b.key === 'whole' ? 1 : 0))
})

/** A term as the picker names it: its name, and whether it is the one running now. */
function termLabel(term) {
  const name = localName(term) || `${term.code || ''}`
  return term.is_active ? t(`${BASE}.termRunning`, { name }) : name
}

function optionLabel(item) {
  return t(`${BASE}.option`, {
    name: versionLabel(item),
    status: t(`${VKEY}.statuses.${item.status}`),
  })
}

/** What the version's status means for the board, and the step that goes with it. */
const banner = computed(() => {
  const version = props.version
  if (!version) {
    return { tone: 'info', icon: 'bi bi-info-circle', text: t(`${BASE}.none`) }
  }
  const can = version.can ?? {}
  const open = Number(version.open_comments) || 0
  switch (version.status) {
    case 'submitted':
      return {
        tone: 'wait',
        icon: 'bi bi-hourglass-split',
        text: t(`${BASE}.banners.submitted`),
        action: can.withdraw
          ? {
              event: 'withdraw',
              icon: 'bi bi-arrow-counterclockwise',
              label: t(`${VKEY}.actions.withdraw`),
            }
          : null,
      }
    case 'returned':
      return {
        tone: 'bad',
        icon: 'bi bi-arrow-return-left',
        text: open
          ? t(`${BASE}.banners.returned`, {
              open: t(countKey(`${VKEY}.card.comments`, open), { count: open }),
            })
          : t(`${BASE}.banners.returnedDone`),
        action: { event: 'comments', icon: 'bi bi-chat-left-text', label: t(`${BASE}.comments`) },
      }
    case 'approved':
      return {
        tone: 'ok',
        icon: 'bi bi-patch-check',
        text: t(`${BASE}.banners.approved`),
        action: can.clone ? copyAction() : null,
      }
    case 'published':
      return {
        tone: 'ok',
        icon: 'bi bi-broadcast',
        text: t(`${BASE}.banners.published`),
        action: can.clone ? copyAction() : null,
      }
    case 'archived':
      return {
        tone: 'muted',
        icon: 'bi bi-archive',
        text: t(`${BASE}.banners.archived`),
        action: can.clone ? copyAction() : null,
      }
    default:
      return props.editable
        ? null
        : { tone: 'muted', icon: 'bi bi-eye', text: t(`${BASE}.banners.readOnly`) }
  }
})

function copyAction() {
  return { event: 'new', args: [true], icon: 'bi bi-files', label: t(`${BASE}.copy`) }
}
</script>

<style scoped>
.vb {
  display: grid;
  gap: 10px;
  padding: 12px 14px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-lg);
  background:
    linear-gradient(
      120deg,
      color-mix(in srgb, var(--vb-tint, #6366f1) 7%, transparent),
      transparent 55%
    ),
    var(--ot-surface);
  box-shadow: var(--ot-shadow-sm);
}

.vb.is-draft {
  --vb-tint: #6366f1;
}

.vb.is-submitted {
  --vb-tint: #f59e0b;
}

.vb.is-returned {
  --vb-tint: #e11d48;
}

.vb.is-approved {
  --vb-tint: #0d9488;
}

.vb.is-published {
  --vb-tint: #10b981;
}

.vb.is-archived {
  --vb-tint: #94a3b8;
}

.vb__row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px 14px;
}

.vb__icon {
  flex: none;
  display: grid;
  place-items: center;
  width: 40px;
  height: 40px;
  border-radius: 12px;
  background: color-mix(in srgb, var(--vb-tint, #6366f1) 14%, var(--ot-surface));
  color: color-mix(in srgb, var(--vb-tint, #6366f1) 80%, #0f172a);
  font-size: 17px;
}

.vb__who {
  display: grid;
  gap: 1px;
  min-width: 0;
}

.vb__eyebrow {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  letter-spacing: var(--ot-track-wide);
  color: var(--ot-text-faint);
}

.vb__name {
  font-size: var(--ot-t-md);
  font-weight: 700;
  color: var(--ot-text);
  overflow-wrap: anywhere;
}

.vb__pick {
  position: relative;
  display: inline-flex;
  align-items: center;
  max-width: 100%;
}

.vb__pick select {
  max-width: min(360px, 70vw);
  height: 32px;
  padding-inline: 2px 26px;
  border: none;
  border-radius: 8px;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-md);
  font-weight: 700;
  color: var(--ot-text);
  text-overflow: ellipsis;
  appearance: none;
  cursor: pointer;
}

.vb__pick select:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.vb__chev {
  position: absolute;
  inset-inline-end: 8px;
  font-size: 10px;
  color: var(--ot-text-faint);
  pointer-events: none;
}

.vb__term {
  position: relative;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  max-width: 100%;
  height: 34px;
  padding-inline: 10px 4px;
  border: 1px solid color-mix(in srgb, var(--vb-tint, #6366f1) 30%, var(--ot-border));
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--vb-tint, #6366f1) 6%, var(--ot-surface));
  color: color-mix(in srgb, var(--vb-tint, #6366f1) 75%, #0f172a);
}

.vb__term-label {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  white-space: nowrap;
}

.vb__term select {
  min-width: 0;
  max-width: min(260px, 52vw);
  height: 30px;
  padding-inline: 2px 24px;
  border: none;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text);
  text-overflow: ellipsis;
  appearance: none;
  cursor: pointer;
}

.vb__term select:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
  border-radius: 8px;
}

.vb__term select:disabled {
  cursor: not-allowed;
  opacity: 0.6;
}

.vb__chips {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
}

.vb__chip {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  height: 26px;
  padding: 0 10px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  white-space: nowrap;
}

.vb__chip.is-force {
  background: color-mix(in srgb, var(--ot-emerald) 15%, transparent);
  color: #047857;
}

.vb__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-inline-start: auto;
}

.vb__btn {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 34px;
  padding: 0 12px;
  border: 1px solid var(--ot-border);
  border-radius: 10px;
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  text-decoration: none;
  cursor: pointer;
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.vb__btn:hover:not(:disabled) {
  border-color: color-mix(in srgb, #7c3aed 40%, transparent);
  color: #6d28d9;
}

.vb__btn:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.vb__btn:disabled {
  opacity: 0.55;
  cursor: progress;
}

.vb__btn.is-hot {
  border-color: color-mix(in srgb, var(--ot-amber) 50%, transparent);
  background: color-mix(in srgb, var(--ot-amber) 9%, var(--ot-surface));
  color: #92400e;
}

.vb__count {
  min-width: 18px;
  padding: 0 5px;
  border-radius: var(--ot-r-pill);
  background: #f59e0b;
  color: #fff;
  font-size: var(--ot-t-2xs);
  text-align: center;
  animation: beat 2.4s var(--ot-ease-in-out) infinite;
}

@keyframes beat {
  50% {
    transform: scale(1.12);
  }
}

.vb__banner {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 10px;
  margin: 0;
  padding: 9px 12px;
  border-radius: var(--ot-r-md);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  line-height: var(--ot-lh-base);
}

.vb__banner-text {
  flex: 1 1 260px;
  min-width: 0;
}

.vb__banner.is-info {
  background: color-mix(in srgb, #6366f1 9%, var(--ot-surface));
  color: #3730a3;
}

.vb__banner.is-wait {
  background: color-mix(in srgb, var(--ot-amber) 12%, var(--ot-surface));
  color: #92400e;
}

.vb__banner.is-bad {
  background: #fff1f2;
  color: #9f1239;
}

.vb__banner.is-ok {
  background: color-mix(in srgb, var(--ot-emerald) 10%, var(--ot-surface));
  color: #065f46;
}

.vb__banner.is-muted {
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
}

.vb__banner-act {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 30px;
  padding: 0 12px;
  border: 1px solid currentColor;
  border-radius: 9px;
  background: color-mix(in srgb, #fff 70%, transparent);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: inherit;
  cursor: pointer;
}

.vb__banner-act:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.swap-enter-active,
.swap-leave-active {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease);
}

.swap-enter-from,
.swap-leave-to {
  opacity: 0;
  transform: translateY(-4px);
}

@media (max-width: 640px) {
  .vb__actions {
    margin-inline-start: 0;
    width: 100%;
  }

  .vb__btn {
    flex: 1 1 auto;
    justify-content: center;
  }
}

@media (prefers-reduced-motion: reduce) {
  .vb__count {
    animation: none;
  }
}
</style>
