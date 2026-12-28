<template>
  <AppSidePanel
    :close-label="t(`${KEY}.actions.close`)"
    :eyebrow="eyebrow"
    :icon="STATUS_ICONS[version?.status] || 'bi bi-layers'"
    :open="open"
    :title="version ? versionLabel(version) : t(`${KEY}.title`)"
    tone="violet"
    @close="$emit('close')"
  >
    <template v-if="version" #chips>
      <span class="re__chip">
        <i :class="STATUS_ICONS[version.status]" aria-hidden="true"></i>
        {{ t(`${KEY}.statuses.${version.status}`) }}
      </span>
      <span class="re__chip">
        <i class="bi bi-diagram-3" aria-hidden="true"></i>{{ scopeLabel(version, locale) }}
      </span>
      <span v-if="version.in_force" class="re__chip">
        <i class="bi bi-broadcast-pin" aria-hidden="true"></i>{{ t(`${KEY}.inForce`) }}
      </span>
      <span v-if="version.name" class="re__chip">#{{ version.version_no }}</span>
    </template>

    <template v-if="version" #tools>
      <div
        ref="tabsEl"
        class="tabs"
        role="tablist"
        :aria-label="t(`${KEY}.tabs.label`)"
        @keydown="onTabKey"
      >
        <button
          v-for="item in tabs"
          :id="`${uid}-tab-${item.id}`"
          :key="item.id"
          type="button"
          class="tabs__btn"
          role="tab"
          :class="{ 'is-on': tab === item.id }"
          :aria-controls="`${uid}-panel`"
          :aria-selected="tab === item.id ? 'true' : 'false'"
          :tabindex="tab === item.id ? 0 : -1"
          @click="$emit('tab', item.id)"
        >
          <i :class="item.icon" aria-hidden="true"></i>
          <span>{{ t(`${KEY}.tabs.${item.id}`) }}</span>
          <span v-if="item.count" class="tabs__count">{{ item.count }}</span>
          <span
            v-if="item.problem"
            class="tabs__flag"
            role="img"
            :aria-label="item.problemLabel || t(`${KEY}.check.failed`)"
          ></span>
        </button>
      </div>
    </template>

    <div v-if="loading && !version" class="wait" aria-busy="true">
      <span v-for="n in 4" :key="n" class="wait__block" :style="{ '--i': n }"></span>
    </div>

    <div v-else-if="error" class="fail" role="alert">
      <span class="fail__icon"><i class="bi bi-wifi-off" aria-hidden="true"></i></span>
      <p class="fail__text">{{ t(error) }}</p>
      <AppButton icon="bi bi-arrow-clockwise" @click="$emit('retry')">
        {{ t(`${KEY}.actions.retry`) }}
      </AppButton>
    </div>

    <div
      v-else-if="version"
      :id="`${uid}-panel`"
      class="vp"
      role="tabpanel"
      :aria-labelledby="`${uid}-tab-${tab}`"
    >
      <transition name="pane" mode="out-in">
        <!-- ---- The version ---------------------------------------------------- -->
        <div v-if="tab === 'overview'" key="overview" class="pane">
          <section class="vp__status" :class="`is-${version.status}`">
            <VersionStatus :status="version.status" />
            <p>{{ t(`${KEY}.statusHints.${version.status}`) }}</p>
          </section>

          <section v-if="publishNote" class="vp__note" :class="`is-${publishNote.tone}`">
            <i :class="publishNote.icon" aria-hidden="true"></i>
            {{ publishNote.text }}
          </section>

          <section class="card">
            <h3 class="card__title">{{ t(`${KEY}.panel.facts`) }}</h3>
            <dl class="facts">
              <div>
                <dt>{{ t(`${KEY}.scopes.label`) }}</dt>
                <dd>{{ scopeLabel(version, locale) }}</dd>
              </div>
              <div>
                <dt>{{ t(`${KEY}.term`) }}</dt>
                <dd>{{ localName(version.term) || '—' }}</dd>
              </div>
              <div>
                <dt>{{ t(`${KEY}.panel.lectures`) }}</dt>
                <dd>
                  {{
                    version.lectures_count
                      ? t(countKey(`${KEY}.card.lectures`, version.lectures_count), {
                          count: version.lectures_count,
                        })
                      : t(`${KEY}.card.lecturesZero`)
                  }}
                </dd>
              </div>
              <div>
                <dt>{{ t(`${KEY}.panel.source`) }}</dt>
                <dd>
                  {{ t(`${KEY}.sources.${version.source}`) }}
                  <template v-if="version.selected_algorithm">
                    · {{ algorithmName(version.selected_algorithm) }}
                  </template>
                </dd>
              </div>
              <div v-if="version.cloned_from">
                <dt>{{ t(`${KEY}.sources.cloned`) }}</dt>
                <dd>
                  {{ t(`${KEY}.card.clonedFrom`, { name: versionLabel(version.cloned_from) }) }}
                </dd>
              </div>
            </dl>
          </section>

          <section class="card">
            <h3 class="card__title">{{ t(`${KEY}.history.title`) }}</h3>
            <dl class="facts">
              <div v-for="row in people" :key="row.key">
                <dt>{{ t(`${KEY}.people.${row.key}`) }}</dt>
                <dd>
                  <template v-if="row.name">{{ row.name }} · </template>{{ row.at }}
                </dd>
              </div>
            </dl>
          </section>

          <section class="card">
            <h3 class="card__title">{{ t(`${KEY}.panel.notes`) }}</h3>
            <p v-if="version.notes" class="vp__notes">{{ version.notes }}</p>
            <p v-else class="vp__muted">{{ t(`${KEY}.panel.noNotes`) }}</p>
          </section>
        </div>

        <!-- ---- The checklist ---------------------------------------------------- -->
        <div v-else-if="tab === 'checklist'" key="checklist" class="pane">
          <p class="vp__muted">{{ t(`${KEY}.check.hint`) }}</p>
          <ChecklistView
            :checklist="version.checklist"
            :running="busy === 'check'"
            :stale="Boolean(version.stale)"
          />
          <AppButton
            v-if="canCheck"
            icon="bi bi-clipboard-check"
            :loading="busy === 'check'"
            variant="primary"
            @click="$emit('check')"
          >
            {{ version.checklist ? t(`${KEY}.actions.recheck`) : t(`${KEY}.actions.check`) }}
          </AppButton>
        </div>

        <!-- ---- Quality and conflicts (Phase 6, step 8) ---------------------------- -->
        <div v-else-if="tab === 'quality'" key="quality" class="pane">
          <VersionQuality
            :can-check="canCheck"
            :can-open="canOpenLectures"
            :checking="Boolean(conflicts?.checking)"
            :data="conflicts?.data ?? null"
            :error="conflicts?.error || ''"
            :ignore="conflicts?.ignore ?? null"
            :loading="Boolean(conflicts?.loading)"
            :restore="conflicts?.restore ?? null"
            @check="$emit('check-quality')"
            @retry="$emit('retry-quality')"
            @reveal="(id) => $emit('focus-lecture', id)"
          />
        </div>

        <!-- ---- Comments ---------------------------------------------------------- -->
        <div v-else-if="tab === 'comments'" key="comments" class="pane">
          <p class="vp__muted">{{ t(`${KEY}.comments.hint`) }}</p>
          <CommentsThread
            ref="threadRef"
            :busy="commentBusy"
            :can-write="Boolean(version.can?.comment)"
            :comments="comments"
            :current-user-id="currentUserId"
            :loading="commentsLoading"
            :read-only-note="version.status === 'archived' ? t(`${KEY}.comments.readOnly`) : ''"
            @add="(payload) => $emit('add-comment', payload)"
            @focus="(id) => $emit('focus-lecture', id)"
            @remove="(comment) => $emit('remove-comment', comment)"
            @resolve="(comment, resolved) => $emit('resolve-comment', comment, resolved)"
          />
        </div>

        <!-- ---- History ----------------------------------------------------------- -->
        <div v-else key="history" class="pane">
          <VersionHistory :history="history" :loading="historyLoading" />
        </div>
      </transition>
    </div>

    <template v-if="version && actions.length" #foot>
      <div class="vp__actions">
        <AppButton
          v-for="action in actions"
          :key="action.id"
          :disabled="Boolean(busy) && busy !== action.id"
          :icon="action.icon"
          :loading="busy === action.id"
          :tag="action.to ? 'RouterLink' : 'button'"
          :to="action.to"
          :variant="action.variant"
          @click="action.to ? null : $emit('action', action.id)"
        >
          {{ action.label }}
        </AppButton>
      </div>
    </template>
  </AppSidePanel>
</template>

<script setup>
/**
 * One version of a term's timetable in a side panel (Phase 6, step 5): its
 * status and what it means, what it would replace if published, its facts
 * and who did what; its checklist; its comments; its history. The foot holds
 * the steps the person may take on it now.
 */
import { computed, nextTick, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppSidePanel from '@/components/common/AppSidePanel.vue'
import {
  KEY,
  scopeLabel,
  STATUS_ICONS,
  versionLabel,
  versionPeople,
} from '@/features/schedule-versions/lib/versions'
import ChecklistView from '@/features/schedule-versions/ui/components/ChecklistView.vue'
import CommentsThread from '@/features/schedule-versions/ui/components/CommentsThread.vue'
import VersionHistory from '@/features/schedule-versions/ui/components/VersionHistory.vue'
import VersionQuality from '@/features/schedule-versions/ui/components/VersionQuality.vue'
import VersionStatus from '@/features/schedule-versions/ui/components/VersionStatus.vue'
import { countKey } from '@/lib/countKey'
import { localName } from '@/lib/names'

const props = defineProps({
  open: { type: Boolean, default: false },
  /** The version as `GET /schedule-versions/{id}` presents it. */
  version: { type: Object, default: null },
  loading: { type: Boolean, default: false },
  /** An i18n key, when it could not be loaded. */
  error: { type: String, default: '' },
  tab: { type: String, default: 'overview' },
  history: { type: Array, default: () => [] },
  historyLoading: { type: Boolean, default: false },
  comments: { type: Array, default: () => [] },
  commentsLoading: { type: Boolean, default: false },
  commentBusy: { type: String, default: '' },
  /** '' or the step being taken. */
  busy: { type: String, default: '' },
  currentUserId: { type: String, default: '' },
  /** The checklist can be run: whoever builds or reviews timetables. */
  canCheck: { type: Boolean, default: false },
  /** The board can be opened on it. */
  canBuild: { type: Boolean, default: false },
  /** The term the board builds: only its versions open there. */
  boardTermId: { type: String, default: '' },
  /** The approvals page can be opened on it. */
  canReview: { type: Boolean, default: false },
  /**
   * Its conflicts and quality (step 8): { data, loading, checking, error,
   * ignore(conflict, reason), restore(conflict) }.
   */
  conflicts: { type: Object, default: null },
})

const emit = defineEmits([
  'close',
  'retry',
  'tab',
  'check',
  'action',
  'add-comment',
  'resolve-comment',
  'remove-comment',
  'focus-lecture',
  'check-quality',
  'retry-quality',
])

const { t, locale } = useI18n()
const uid = `vp-${Math.random().toString(36).slice(2, 8)}`
const tabsEl = ref(null)
const threadRef = ref(null)

const eyebrow = computed(() =>
  props.version?.term
    ? t(`${KEY}.panel.eyebrow`, { term: localName(props.version.term) })
    : t(`${KEY}.title`),
)

const tabs = computed(() => [
  { id: 'overview', icon: 'bi bi-layers' },
  {
    id: 'checklist',
    icon: 'bi bi-clipboard-check',
    problem: props.version?.check_ok === false,
  },
  {
    id: 'quality',
    icon: 'bi bi-speedometer2',
    problem: qualityProblem.value,
    problemLabel: t(`${KEY}.quality.flag`),
  },
  { id: 'comments', icon: 'bi bi-chat-left-text', count: props.version?.open_comments || 0 },
  { id: 'history', icon: 'bi bi-clock-history' },
])

const people = computed(() => versionPeople(props.version, locale.value))

/**
 * Once its list is read: a hard conflict in it, or a quality under the
 * minimum set for submitting. (The checklist's own count is wider: it counts
 * sections left without lectures too, and its tab says so.)
 */
const qualityProblem = computed(() => {
  const data = props.conflicts?.data
  if (!data) return false
  if ((Number(data.counts?.hard) || 0) > 0) return true
  const quality = data.quality
  return Boolean(
    quality &&
    quality.minimum !== null &&
    quality.minimum !== undefined &&
    quality.score !== null &&
    quality.score < quality.minimum,
  )
})

/** Where a lecture of the version can be seen: the approvals page, or the board. */
const canOpenLectures = computed(() => {
  const version = props.version
  if (!version) return false
  return (
    (props.canReview && ['submitted', 'approved'].includes(version.status)) ||
    (props.canBuild && version.semester_id === props.boardTermId)
  )
})

/** What publishing it would do, for a version not published yet. */
const publishNote = computed(() => {
  const version = props.version
  if (!version || ['published', 'archived'].includes(version.status)) return null
  if (version.scope_clash) {
    return { tone: 'bad', icon: 'bi bi-sign-stop', text: t(`${KEY}.panel.scopeClash`) }
  }
  const names = (version.replaces ?? []).map((item) => versionLabel(item))
  if (names.length) {
    return {
      tone: 'info',
      icon: 'bi bi-arrow-left-right',
      text: t(`${KEY}.panel.replaces`, { names: names.join(locale.value === 'ar' ? '، ' : ', ') }),
    }
  }
  return { tone: 'info', icon: 'bi bi-stars', text: t(`${KEY}.panel.replacesNothing`) }
})

/** The steps the person may take on the version now, the main one first. */
const actions = computed(() => {
  const version = props.version
  if (!version) return []
  const can = version.can ?? {}
  const label = (id) => t(`${KEY}.actions.${id}`)
  const list = []
  if (can.publish) list.push({ id: 'publish', icon: 'bi bi-broadcast', variant: 'primary' })
  if (can.approve) list.push({ id: 'approve', icon: 'bi bi-patch-check', variant: 'primary' })
  if (can.return) list.push({ id: 'return', icon: 'bi bi-arrow-return-left', variant: 'ghost' })
  if (can.submit) list.push({ id: 'submit', icon: 'bi bi-send', variant: 'primary' })
  if (can.withdraw) {
    list.push({ id: 'withdraw', icon: 'bi bi-arrow-counterclockwise', variant: 'ghost' })
  }
  if (
    props.canBuild &&
    version.status !== 'archived' &&
    version.semester_id === props.boardTermId &&
    (can.update || can.submit)
  ) {
    list.push({
      id: 'openBoard',
      icon: 'bi bi-calendar3-week',
      variant: 'ghost',
      to: { name: 'coordinator-weekly-schedule', query: { version: version.id } },
    })
  }
  if (props.canReview && ['submitted', 'approved'].includes(version.status)) {
    list.push({
      id: 'review',
      icon: 'bi bi-clipboard-check',
      variant: 'ghost',
      to: { name: 'timetable-approvals', query: { version: version.id } },
    })
  }
  if (can.clone) list.push({ id: 'clone', icon: 'bi bi-files', variant: 'quiet' })
  if (can.rename) list.push({ id: 'rename', icon: 'bi bi-pencil', variant: 'quiet' })
  if (can.delete) list.push({ id: 'delete', icon: 'bi bi-trash3', variant: 'danger' })
  return list.map((item) => ({ ...item, label: label(item.id) }))
})

function algorithmName(value) {
  const key = `${KEY}.panel.algorithms.${value}`
  return t(key)
}

async function onTabKey(event) {
  const ids = tabs.value.map((item) => item.id)
  const at = ids.indexOf(props.tab)
  const rtl = getComputedStyle(tabsEl.value).direction === 'rtl'
  let next = null
  if (event.key === (rtl ? 'ArrowLeft' : 'ArrowRight')) next = (at + 1) % ids.length
  else if (event.key === (rtl ? 'ArrowRight' : 'ArrowLeft'))
    next = (at - 1 + ids.length) % ids.length
  else if (event.key === 'Home') next = 0
  else if (event.key === 'End') next = ids.length - 1
  if (next === null) return
  event.preventDefault()
  emit('tab', ids[next])
  await nextTick()
  tabsEl.value?.querySelectorAll('[role="tab"]')[next]?.focus()
}

/** Empties the comment box once the comment is saved. */
function clearComment() {
  threadRef.value?.clear()
}

defineExpose({ clearComment })
</script>

<style scoped>
/* ---- Tabs, on the tinted header --------------------------------------------------- */

.tabs {
  display: flex;
  gap: 4px;
  padding: 4px;
  border-radius: 12px;
  background: color-mix(in srgb, #fff 55%, transparent);
  overflow-x: auto;
  scrollbar-width: none;
}

.tabs__btn {
  position: relative;
  flex: 1 0 auto;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  height: 34px;
  padding: 0 12px;
  border: none;
  border-radius: 9px;
  background: transparent;
  color: #5b21b6;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  white-space: nowrap;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-fast) var(--ot-ease);
}

.tabs__btn:hover:not(.is-on) {
  background: color-mix(in srgb, #fff 50%, transparent);
}

.tabs__btn.is-on {
  background: #fff;
  color: #2e1065;
  box-shadow:
    0 1px 2px rgba(46, 16, 101, 0.12),
    0 6px 14px -8px rgba(46, 16, 101, 0.45);
}

.tabs__btn:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.tabs__count {
  display: inline-grid;
  place-items: center;
  min-width: 18px;
  height: 18px;
  padding: 0 5px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--ot-amber) 22%, transparent);
  color: #92400e;
  font-size: var(--ot-t-2xs);
  font-variant-numeric: tabular-nums;
}

.tabs__flag {
  position: absolute;
  inset-block-start: 5px;
  inset-inline-end: 6px;
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: #e11d48;
}

/* ---- The panes --------------------------------------------------------------------- */

.pane {
  display: grid;
  gap: 12px;
}

.pane-enter-active,
.pane-leave-active {
  transition:
    opacity var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease);
}

.pane-enter-from,
.pane-leave-to {
  opacity: 0;
  transform: translateY(5px);
}

.vp__status {
  display: grid;
  justify-items: start;
  gap: 6px;
  padding: 12px 14px;
  border-radius: var(--ot-r-md);
  background: var(--ot-surface-2);
}

.vp__status p {
  margin: 0;
  font-size: var(--ot-t-sm);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}

.vp__note {
  display: flex;
  align-items: flex-start;
  gap: 9px;
  padding: 10px 12px;
  border-radius: var(--ot-r-md);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  line-height: var(--ot-lh-base);
}

.vp__note.is-info {
  background: color-mix(in srgb, #6366f1 9%, var(--ot-surface));
  color: #3730a3;
}

.vp__note.is-bad {
  background: #fff1f2;
  color: #9f1239;
}

.card {
  display: grid;
  gap: 8px;
  padding: 14px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
}

.card__title {
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
}

.facts {
  display: grid;
  gap: 7px;
  margin: 0;
}

.facts div {
  display: grid;
  grid-template-columns: minmax(110px, 38%) minmax(0, 1fr);
  gap: 10px;
  font-size: var(--ot-t-xs);
}

.facts dt {
  font-weight: 600;
  color: var(--ot-text-faint);
}

.facts dd {
  margin: 0;
  font-weight: 600;
  color: var(--ot-text);
  overflow-wrap: anywhere;
}

.vp__notes {
  margin: 0;
  font-size: var(--ot-t-sm);
  line-height: var(--ot-lh-base);
  color: var(--ot-text);
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}

.vp__muted {
  margin: 0;
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-faint);
}

.vp__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.vp__actions :deep(.ot-btn) {
  height: 36px;
  font-size: var(--ot-t-xs);
}

@media (max-width: 420px) {
  .facts div {
    grid-template-columns: minmax(0, 1fr);
    gap: 1px;
  }

  .vp__actions :deep(.ot-btn) {
    flex: 1 1 auto;
  }
}

/* ---- Waiting, and failing ------------------------------------------------------------ */

.wait {
  display: grid;
  gap: 12px;
}

.wait__block {
  height: 92px;
  border-radius: var(--ot-r-md);
  background: linear-gradient(
    90deg,
    var(--ot-surface-3) 25%,
    color-mix(in srgb, var(--ot-surface-3) 55%, #fff) 37%,
    var(--ot-surface-3) 63%
  );
  background-size: 400% 100%;
  animation: ot-sweep 1.5s var(--ot-ease-in-out) infinite;
  animation-delay: calc(var(--i) * 90ms);
}

.fail {
  display: grid;
  justify-items: center;
  gap: 10px;
  padding: 30px 12px;
  text-align: center;
}

.fail__icon {
  display: grid;
  place-items: center;
  width: 48px;
  height: 48px;
  border-radius: 50%;
  background: var(--ot-surface-3);
  color: var(--ot-text-faint);
  font-size: 19px;
}

.fail__text {
  margin: 0;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

@media (prefers-reduced-motion: reduce) {
  .wait__block {
    animation: none;
  }

  .pane-enter-active,
  .pane-leave-active {
    transition: none;
  }
}
</style>
