<template>
  <section class="cc" :aria-label="t(`${KEY}.conflicts.title`)">
    <header class="cc__head">
      <span class="cc__icon" :class="{ 'is-clean': !open.length }" aria-hidden="true">
        <i :class="open.length ? 'bi bi-shield-exclamation' : 'bi bi-shield-check'"></i>
      </span>
      <div class="cc__titles">
        <h3 class="cc__title">
          {{ t(`${KEY}.conflicts.title`) }}
          <i
            v-if="checking"
            class="bi bi-arrow-repeat cc__spin cc__checking"
            :title="t(`${KEY}.conflicts.checking`)"
            aria-hidden="true"
          ></i>
        </h3>
        <p class="cc__sub">
          {{
            open.length
              ? t(`${KEY}.conflicts.summary`, { hard: counts.hard, soft: counts.soft })
              : t(`${KEY}.conflicts.clean`)
          }}
        </p>
      </div>
      <button
        v-if="editable && counts.hard"
        type="button"
        class="cc__fix-all"
        :disabled="busy"
        :title="t(`${KEY}.conflicts.fixAllHint`)"
        @click="$emit('fixAll')"
      >
        <i :class="busy ? 'bi bi-arrow-repeat cc__spin' : 'bi bi-magic'" aria-hidden="true"></i>
        {{ t(`${KEY}.conflicts.fixAll`) }}
      </button>
    </header>

    <div
      v-if="counts.soft || counts.ignored"
      class="cc__filters"
      role="tablist"
      :aria-label="t(`${KEY}.conflicts.filterLabel`)"
    >
      <button
        v-for="option in FILTERS"
        :key="option"
        type="button"
        role="tab"
        class="cc__filter"
        :class="{ 'is-on': filter === option }"
        :aria-selected="filter === option ? 'true' : 'false'"
        @click="filter = option"
      >
        {{ t(`${KEY}.conflicts.filters.${option}`) }}
        <small>{{ filterCount(option) }}</small>
      </button>
    </div>

    <div v-if="!open.length && filter !== 'ignored'" class="cc__clean">
      <span class="cc__clean-art" aria-hidden="true">
        <i class="bi bi-patch-check-fill"></i>
      </span>
      <p>{{ t(`${KEY}.conflicts.cleanText`) }}</p>
    </div>

    <section v-for="group in groups" :key="group.type" class="cc__group">
      <button
        type="button"
        class="cc__group-head"
        :class="`is-${group.severity}`"
        :aria-expanded="folded.has(group.type) ? 'false' : 'true'"
        @click="toggle(group.type)"
      >
        <i :class="CONFLICT_ICONS[group.type] || 'bi bi-exclamation-circle'" aria-hidden="true"></i>
        <span>{{ typeTitle(group.type) }}</span>
        <small>{{ group.items.length }}</small>
        <i
          :class="folded.has(group.type) ? 'bi bi-chevron-down' : 'bi bi-chevron-up'"
          class="cc__chev"
          aria-hidden="true"
        ></i>
      </button>

      <ul v-show="!folded.has(group.type)" class="cc__items">
        <li
          v-for="item in shownItems(group)"
          :key="item.key"
          class="cc__item"
          :class="[`is-${item.severity}`, { 'is-aside': item.status === 'ignored' }]"
        >
          <p class="cc__say">
            <span class="cc__sev" :class="`is-${item.severity}`">{{
              t(`${KEY}.conflicts.severity.${item.severity}`)
            }}</span>
            {{ item.sentence }}
          </p>
          <div class="cc__lectures">
            <component
              :is="canReveal ? 'button' : 'span'"
              v-for="session in item.lectures"
              :key="session.id"
              :type="canReveal ? 'button' : undefined"
              class="cc__lecture"
              :class="{ 'is-primary': session.id === item.primary, 'is-still': !canReveal }"
              @click="canReveal && $emit('reveal', session.id)"
            >
              <bdi class="cc__code">{{ session.course_code || '—' }}</bdi>
              <span class="cc__when">
                {{ dayName(session.day) }}
                <span dir="ltr">{{ session.start }}–{{ session.end }}</span>
              </span>
              <i v-if="session.is_locked" class="bi bi-lock-fill" aria-hidden="true"></i>
            </component>
          </div>
          <p v-if="item.status === 'ignored'" class="cc__aside-note">
            <i class="bi bi-eye-slash" aria-hidden="true"></i>
            <span>{{
              item.note
                ? t(`${KEY}.conflicts.aside.by`, {
                    name: personName(item.ignored_by),
                    note: item.note,
                  })
                : t(`${KEY}.conflicts.aside.byNoNote`, { name: personName(item.ignored_by) })
            }}</span>
          </p>

          <div class="cc__actions">
            <button
              v-if="canReveal && item.lectures.length"
              type="button"
              class="cc__btn"
              @click="$emit('reveal', item.primary)"
            >
              <i class="bi bi-crosshair" aria-hidden="true"></i>
              {{ t(`${KEY}.conflicts.show`) }}
            </button>
            <button
              v-if="canSuggest(item)"
              type="button"
              class="cc__btn cc__btn--fix"
              :aria-expanded="expanded === item.key ? 'true' : 'false'"
              @click="toggleFixes(item)"
            >
              <i class="bi bi-stars" aria-hidden="true"></i>
              {{ t(`${KEY}.conflicts.fixes.toggle`) }}
            </button>
            <button
              v-else-if="item.source === 'board' && editable && canFix(item)"
              type="button"
              class="cc__btn cc__btn--fix"
              :disabled="busy || fixing === item.key"
              :title="t(`${KEY}.conflicts.fixHint`)"
              @click="$emit('fix', item)"
            >
              <i
                :class="fixing === item.key ? 'bi bi-arrow-repeat cc__spin' : 'bi bi-stars'"
                aria-hidden="true"
              ></i>
              {{ t(`${KEY}.conflicts.fix`) }}
            </button>
            <button
              v-if="canDecide && item.severity === 'soft' && item.status === 'open'"
              type="button"
              class="cc__btn"
              @click="askReason(item)"
            >
              <i class="bi bi-eye-slash" aria-hidden="true"></i>
              {{ t(`${KEY}.conflicts.aside.action`) }}
            </button>
            <button
              v-if="canDecide && item.status === 'ignored'"
              type="button"
              class="cc__btn"
              :disabled="deciding === item.key"
              @click="restoreItem(item)"
            >
              <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
              {{ t(`${KEY}.conflicts.aside.restore`) }}
            </button>
          </div>

          <form v-if="asking === item.key" class="cc__reason" @submit.prevent="setAside(item)">
            <label class="cc__reason-label" :for="`cc-reason-${item.key}`">
              {{ t(`${KEY}.conflicts.aside.question`) }}
            </label>
            <input
              :id="`cc-reason-${item.key}`"
              v-model.trim="reason"
              class="cc__reason-input"
              type="text"
              maxlength="500"
              :placeholder="t(`${KEY}.conflicts.aside.placeholder`)"
            />
            <div class="cc__reason-actions">
              <button
                type="submit"
                class="cc__btn cc__btn--fix"
                :disabled="reason.length < 3 || deciding === item.key"
              >
                <i
                  :class="deciding === item.key ? 'bi bi-arrow-repeat cc__spin' : 'bi bi-check2'"
                  aria-hidden="true"
                ></i>
                {{ t(`${KEY}.conflicts.aside.confirm`) }}
              </button>
              <button type="button" class="cc__btn" @click="asking = ''">
                {{ t(`${KEY}.conflicts.aside.cancel`) }}
              </button>
            </div>
          </form>

          <div v-if="expanded === item.key" class="cc__fixes" aria-live="polite">
            <p v-if="fixes[item.key]?.state === 'loading'" class="cc__fixes-note">
              <i class="bi bi-arrow-repeat cc__spin" aria-hidden="true"></i>
              {{ t(`${KEY}.conflicts.fixes.loading`) }}
            </p>
            <p v-else-if="fixes[item.key]?.state === 'failed'" class="cc__fixes-note is-bad">
              <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
              {{ t(`${KEY}.conflicts.fixes.failed`) }}
            </p>
            <p v-else-if="fixes[item.key]?.state === 'gone'" class="cc__fixes-note">
              <i class="bi bi-check2-circle" aria-hidden="true"></i>
              {{ t(`${KEY}.conflicts.fixes.gone`) }}
            </p>
            <p v-else-if="!fixes[item.key]?.list?.length" class="cc__fixes-note">
              <i class="bi bi-hand-index-thumb" aria-hidden="true"></i>
              {{ t(`${KEY}.conflicts.fixes.none`) }}
            </p>
            <ol v-else class="cc__fix-list">
              <li v-for="(fix, at) in fixes[item.key].list" :key="at" class="cc__fix">
                <span class="cc__fix-icon" aria-hidden="true">
                  <i :class="SUGGESTION_ICONS[fix.kind] || 'bi bi-stars'"></i>
                </span>
                <div class="cc__fix-body">
                  <p class="cc__fix-title">{{ fix.text.title }}</p>
                  <p v-if="fix.text.detail" class="cc__fix-detail">{{ fix.text.detail }}</p>
                  <p class="cc__fix-effects">
                    <span
                      v-for="effect in fix.text.effects"
                      :key="effect.key"
                      class="cc__effect"
                      :class="`is-${effect.tone}`"
                      >{{ effect.text }}</span
                    >
                  </p>
                </div>
                <button
                  type="button"
                  class="cc__apply"
                  :disabled="!editable"
                  @click="applyFix(item, fix)"
                >
                  {{ t(`${KEY}.conflicts.fixes.apply`) }}
                </button>
              </li>
            </ol>
          </div>
        </li>
        <li v-if="group.items.length > shownItems(group).length" class="cc__more-row">
          <button type="button" class="cc__more" @click="showAll(group.type)">
            {{
              t(`${KEY}.conflicts.more`, { count: group.items.length - shownItems(group).length })
            }}
          </button>
        </li>
      </ul>
    </section>
  </section>
</template>

<script setup>
/**
 * Every problem in the week, typed and in words (Phase 6, step 8): hard ones
 * first, then the soft ones, each naming its lectures, with the ways to mend
 * it — another room, another time, a swap — found by the server against the
 * whole week and applied in one click as a move of the board's own, which
 * Ctrl+Z undoes. A soft one can be set aside with a reason, and brought back.
 *
 * Where the server has not checked the week (a generated proposal, a week
 * not yet saved as a version), the board's own list stands in, with its
 * one-click move to the best clean place.
 */
import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  CONFLICT_ICONS,
  CONFLICT_ORDER,
  SUGGESTION_ICONS,
} from '@/features/coordinator-schedule/lib/conflictText'
import { localName } from '@/lib/names'

const KEY = 'pages.timetableStudio'
const FILTERS = ['open', 'hard', 'soft', 'ignored']
/** Items shown in a group before "and N more". */
const PER_GROUP = 5

const props = defineProps({
  /**
   * [{ key, type, severity, status, lectures: [session], primary, sentence, note,
   *    ignored_by, movable, source: 'server' | 'board' }]
   */
  items: { type: Array, default: () => [] },
  editable: { type: Boolean, default: false },
  /** The server is checking the week now. */
  checking: { type: Boolean, default: false },
  /** Whether soft conflicts may be set aside here. */
  canDecide: { type: Boolean, default: false },
  busy: { type: Boolean, default: false },
  /** The key of the board's own problem being mended now. */
  fixing: { type: String, default: '' },
  dayName: { type: Function, default: (day) => day },
  /** Whether the board can move a lecture of one of its own problems. */
  canFix: { type: Function, default: () => true },
  /** fn(item) → Promise<{ conflict, suggestions }> */
  suggest: { type: Function, default: null },
  /** fn(suggestion) → { title, detail, effects } */
  describeFix: { type: Function, default: () => ({ title: '', detail: '', effects: [] }) },
  /** fn(item, reason) → Promise */
  ignore: { type: Function, default: null },
  /** fn(item) → Promise */
  restore: { type: Function, default: null },
  /** A lecture named can be shown (on the board, or where the page opens it). */
  canReveal: { type: Boolean, default: true },
})

const emit = defineEmits(['reveal', 'fix', 'fixAll', 'apply'])

const { t, te } = useI18n()
const folded = ref(new Set())
const filter = ref('open')
const expanded = ref('')
const asking = ref('')
const reason = ref('')
const deciding = ref('')
const fixes = reactive({})
const opened = reactive({})

const open = computed(() => props.items.filter((item) => item.status !== 'ignored'))

const counts = computed(() => ({
  hard: open.value.filter((item) => item.severity === 'hard').length,
  soft: open.value.filter((item) => item.severity === 'soft').length,
  ignored: props.items.length - open.value.length,
}))

function filterCount(option) {
  if (option === 'open') return open.value.length
  return option === 'ignored' ? counts.value.ignored : counts.value[option]
}

const groups = computed(() => {
  const chosen = props.items.filter((item) => {
    if (filter.value === 'ignored') return item.status === 'ignored'
    if (item.status === 'ignored') return false
    return filter.value === 'open' || item.severity === filter.value
  })
  const byType = new Map()
  for (const item of chosen) {
    if (!byType.has(item.type)) byType.set(item.type, [])
    byType.get(item.type).push(item)
  }
  const rank = (type) => {
    const at = CONFLICT_ORDER.indexOf(type)
    return at < 0 ? CONFLICT_ORDER.length : at
  }
  return [...byType.entries()]
    .map(([type, items]) => ({ type, severity: items[0].severity, items }))
    .sort(
      (a, b) =>
        (a.severity === b.severity ? 0 : a.severity === 'hard' ? -1 : 1) ||
        rank(a.type) - rank(b.type),
    )
})

// The last one set aside brought back: the open list shows again rather than an empty one.
watch(
  () => counts.value.ignored,
  (ignored) => {
    if (!ignored && filter.value === 'ignored') filter.value = 'open'
  },
)

// A list that has changed leaves no way to mend open that may no longer hold.
watch(
  () => props.items.map((item) => item.key).join('|'),
  () => {
    for (const key of Object.keys(fixes)) delete fixes[key]
    expanded.value = ''
  },
)

function typeTitle(type) {
  return te(`${KEY}.conflicts.types.${type}`) ? t(`${KEY}.conflicts.types.${type}`) : type
}

function shownItems(group) {
  return opened[group.type] ? group.items : group.items.slice(0, PER_GROUP)
}

function showAll(type) {
  opened[type] = true
}

function toggle(type) {
  const next = new Set(folded.value)
  if (next.has(type)) next.delete(type)
  else next.add(type)
  folded.value = next
}

function canSuggest(item) {
  return (
    props.editable &&
    Boolean(props.suggest) &&
    item.source === 'server' &&
    item.movable &&
    item.status === 'open' &&
    item.lectures.some((session) => !session.is_locked)
  )
}

async function toggleFixes(item) {
  if (expanded.value === item.key) {
    expanded.value = ''
    return
  }
  expanded.value = item.key
  if (fixes[item.key]?.state === 'ready' || fixes[item.key]?.state === 'loading') return
  fixes[item.key] = { state: 'loading', list: [] }
  try {
    const answer = await props.suggest(item)
    if (!fixes[item.key]) return
    fixes[item.key] = answer.conflict
      ? {
          state: 'ready',
          list: answer.suggestions.map((fix) => ({ ...fix, text: props.describeFix(fix) })),
        }
      : { state: 'gone', list: [] }
  } catch {
    if (fixes[item.key]) fixes[item.key] = { state: 'failed', list: [] }
  }
}

function applyFix(item, fix) {
  emit('apply', fix, item)
  expanded.value = ''
}

function askReason(item) {
  asking.value = item.key
  reason.value = ''
}

async function setAside(item) {
  if (!props.ignore || reason.value.length < 3) return
  deciding.value = item.key
  try {
    await props.ignore(item, reason.value)
    asking.value = ''
  } catch {
    // The page says why.
  } finally {
    deciding.value = ''
  }
}

async function restoreItem(item) {
  if (!props.restore) return
  deciding.value = item.key
  try {
    await props.restore(item)
  } catch {
    // The page says why.
  } finally {
    deciding.value = ''
  }
}

function personName(person) {
  return localName(person) || '—'
}
</script>

<style scoped>
.cc {
  display: grid;
  gap: 12px;
  padding: 14px;
}

.cc__head {
  display: flex;
  align-items: center;
  gap: 12px;
}

.cc__icon {
  display: grid;
  flex: none;
  place-items: center;
  width: 42px;
  height: 42px;
  border-radius: 14px;
  background: #fff1f2;
  color: #d03b3b;
  font-size: var(--ot-t-lg);
}

.cc__icon.is-clean {
  background: #ecfdf3;
  color: #0ca30c;
}

.cc__titles {
  flex: 1;
  min-width: 0;
}

.cc__title {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: var(--ot-t-base);
  font-weight: 700;
}

.cc__checking {
  font-size: var(--ot-t-sm);
  color: var(--ot-text-faint);
}

.cc__sub {
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.cc__fix-all {
  display: inline-flex;
  flex: none;
  align-items: center;
  gap: 6px;
  min-height: 36px;
  padding: 0 14px;
  border: 0;
  border-radius: var(--ot-r-pill);
  background: linear-gradient(120deg, var(--ot-brand-500), var(--ot-violet));
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: #fff;
  cursor: pointer;
  box-shadow: var(--ot-shadow-glow-soft);
}

.cc__fix-all:disabled {
  opacity: 0.6;
  cursor: progress;
}

.cc__filters {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
  padding: 3px;
  border-radius: var(--ot-r-md);
  background: var(--ot-surface-3);
}

.cc__filter {
  display: inline-flex;
  flex: 1 1 auto;
  align-items: center;
  justify-content: center;
  gap: 6px;
  min-height: 30px;
  padding: 0 10px;
  border: 0;
  border-radius: calc(var(--ot-r-md) - 3px);
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  cursor: pointer;
}

.cc__filter small {
  min-width: 20px;
  padding: 0 6px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--ot-text-faint) 18%, transparent);
  font-size: var(--ot-t-2xs);
}

.cc__filter.is-on {
  background: var(--ot-surface);
  color: var(--ot-text);
  box-shadow: var(--ot-shadow-xs);
}

.cc__clean {
  display: grid;
  justify-items: center;
  gap: 8px;
  padding: 26px 12px;
  border: 1px dashed color-mix(in srgb, #0ca30c 40%, var(--ot-border));
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, #0ca30c 5%, var(--ot-surface));
  text-align: center;
}

.cc__clean-art {
  font-size: var(--ot-t-2xl);
  color: #0ca30c;
}

.cc__clean p {
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.cc__group {
  display: grid;
  gap: 8px;
}

.cc__group-head {
  display: flex;
  align-items: center;
  gap: 8px;
  width: 100%;
  padding: 6px 4px;
  border: 0;
  border-bottom: 1px solid var(--ot-border);
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text);
  text-align: start;
  cursor: pointer;
}

.cc__group-head small {
  min-width: 22px;
  padding: 0 7px;
  border-radius: var(--ot-r-pill);
  background: #fff1f2;
  font-size: var(--ot-t-2xs);
  color: #be123c;
  text-align: center;
}

.cc__group-head.is-soft small {
  background: #fff7e6;
  color: #b45309;
}

.cc__chev {
  margin-inline-start: auto;
  color: var(--ot-text-faint);
}

.cc__items {
  display: grid;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.cc__item {
  display: grid;
  gap: 8px;
  padding: 10px 12px;
  border: 1px solid var(--ot-border);
  border-inline-start: 3px solid #fb7185;
  border-radius: 12px;
  background: var(--ot-surface);
}

.cc__item.is-soft {
  border-inline-start-color: #f59e0b;
}

.cc__item.is-aside {
  border-inline-start-color: var(--ot-border-strong);
  background: var(--ot-surface-2);
}

.cc__say {
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  line-height: var(--ot-lh-base);
}

.cc__sev {
  display: inline-block;
  margin-inline-end: 4px;
  padding: 0 7px;
  border-radius: var(--ot-r-pill);
  background: #fff1f2;
  font-size: var(--ot-t-2xs);
  font-weight: 700;
  color: #be123c;
  vertical-align: 1px;
}

.cc__sev.is-soft {
  background: #fff7e6;
  color: #b45309;
}

.cc__lectures {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.cc__lecture {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: 28px;
  padding: 0 10px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-2, #f7f8fd);
  font: inherit;
  font-size: var(--ot-t-xs);
  color: var(--ot-text);
  cursor: pointer;
}

.cc__lecture.is-primary {
  border-color: color-mix(in srgb, var(--ot-brand-500) 45%, var(--ot-border));
  background: var(--ot-brand-50);
}

.cc__lecture:hover:not(.is-still) {
  border-color: var(--ot-brand-300);
}

.cc__lecture.is-still {
  cursor: default;
}

.cc__code {
  font-weight: 700;
}

.cc__when {
  font-weight: 600;
  color: var(--ot-text-muted);
}

.cc__aside-note {
  display: flex;
  align-items: baseline;
  gap: 6px;
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  line-height: var(--ot-lh-snug);
  color: var(--ot-text-muted);
}

.cc__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.cc__btn {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  min-height: 30px;
  padding: 0 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-soft, var(--ot-text-muted));
  cursor: pointer;
}

.cc__btn:hover {
  color: var(--ot-text);
  border-color: var(--ot-border-strong);
}

.cc__btn--fix {
  border-color: color-mix(in srgb, var(--ot-brand-500) 40%, var(--ot-border));
  color: var(--ot-brand-700, #4a32cf);
}

.cc__btn:disabled {
  opacity: 0.6;
  cursor: progress;
}

.cc__reason {
  display: grid;
  gap: 6px;
  padding: 10px;
  border-radius: 10px;
  background: var(--ot-surface-2);
}

.cc__reason-label {
  font-size: var(--ot-t-xs);
  font-weight: 600;
}

.cc__reason-input {
  box-sizing: border-box;
  width: 100%;
  min-height: 36px;
  padding: 0 10px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-xs);
  color: var(--ot-text);
}

.cc__reason-input:focus {
  border-color: var(--ot-brand-400);
  outline: none;
  box-shadow: var(--ot-ring);
}

.cc__reason-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.cc__fixes {
  display: grid;
  gap: 6px;
}

.cc__fixes-note {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  padding: 8px 10px;
  border-radius: 10px;
  background: var(--ot-surface-2);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.cc__fixes-note.is-bad {
  color: #b42318;
}

.cc__fix-list {
  display: grid;
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.cc__fix {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 8px 10px;
  border: 1px solid color-mix(in srgb, var(--ot-brand-500) 22%, var(--ot-border));
  border-radius: 10px;
  background: color-mix(in srgb, var(--ot-brand-500) 4%, var(--ot-surface));
}

.cc__fix-icon {
  display: grid;
  flex: none;
  place-items: center;
  width: 30px;
  height: 30px;
  border-radius: 9px;
  background: var(--ot-brand-50);
  color: var(--ot-brand-600);
}

.cc__fix-body {
  display: grid;
  flex: 1;
  gap: 2px;
  min-width: 0;
}

.cc__fix-title {
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  line-height: var(--ot-lh-snug);
}

.cc__fix-detail {
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  line-height: var(--ot-lh-snug);
  color: var(--ot-text-muted);
}

.cc__fix-effects {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
  margin: 2px 0 0;
}

.cc__effect {
  padding: 0 7px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}

.cc__effect.is-good {
  background: #ecfdf3;
  color: #067647;
}

.cc__effect.is-warning {
  background: #fff7e6;
  color: #b45309;
}

.cc__apply {
  flex: none;
  min-height: 30px;
  padding: 0 12px;
  border: 0;
  border-radius: var(--ot-r-pill);
  background: var(--ot-brand-600);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #fff;
  cursor: pointer;
}

.cc__apply:disabled {
  opacity: 0.55;
  cursor: not-allowed;
}

.cc__more-row {
  list-style: none;
}

.cc__more {
  width: 100%;
  min-height: 30px;
  border: 1px dashed var(--ot-border);
  border-radius: 10px;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  cursor: pointer;
}

.cc__btn:focus-visible,
.cc__lecture:focus-visible,
.cc__group-head:focus-visible,
.cc__fix-all:focus-visible,
.cc__filter:focus-visible,
.cc__apply:focus-visible,
.cc__more:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.cc__spin {
  animation: ot-spin 0.9s linear infinite;
}

@media (prefers-reduced-motion: reduce) {
  .cc__spin {
    animation: none;
  }
}

@media (max-width: 460px) {
  .cc__fix {
    flex-wrap: wrap;
  }

  .cc__apply {
    margin-inline-start: 40px;
  }
}
</style>
