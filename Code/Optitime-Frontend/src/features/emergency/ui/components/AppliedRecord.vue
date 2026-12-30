<template>
  <section class="arec" :aria-label="t(`${KEY}.record.title`)">
    <header class="arec__head">
      <div>
        <h2>
          <i class="bi bi-journal-check" aria-hidden="true"></i>{{ t(`${KEY}.record.title`) }}
        </h2>
        <p>{{ t(`${KEY}.record.lead`) }}</p>
      </div>
      <span class="arec__count">{{
        t(`${KEY}.table.shown`, { n: number(filtered.length, locale) })
      }}</span>
    </header>

    <div class="arec__tools">
      <div class="arec__chips" role="group" :aria-label="t(`${KEY}.record.filter`)">
        <button
          v-for="kind in KINDS"
          v-show="kind === 'all' || counts[kind]"
          :key="kind"
          type="button"
          class="arec__chip"
          :class="[`is-${kind}`, { 'is-on': shown === kind }]"
          :aria-pressed="shown === kind ? 'true' : 'false'"
          @click="shown = kind"
        >
          <i v-if="kind !== 'all'" :class="ICONS[kind]" aria-hidden="true"></i>
          {{ t(`${KEY}.record.kinds.${kind}`) }}
          <span class="arec__chip-n">{{ number(counts[kind], locale) }}</span>
        </button>
      </div>
      <div class="arec__find">
        <label class="arec__search">
          <i class="bi bi-search" aria-hidden="true"></i>
          <input
            v-model="search"
            type="search"
            :aria-label="t(`${KEY}.filters.search`)"
            :placeholder="t(`${KEY}.filters.search`)"
          />
        </label>
        <span v-if="dayList.length > 1" class="arec__select">
          <select v-model="day" :aria-label="t(`${KEY}.filters.day`)">
            <option value="">{{ t(`${KEY}.days.all`) }}</option>
            <option v-for="entry in dayList" :key="entry.date" :value="entry.date">
              {{ sayDate(entry.date) }} · {{ number(entry.n, locale) }}
            </option>
          </select>
          <i class="bi bi-chevron-down" aria-hidden="true"></i>
        </span>
      </div>
    </div>

    <p v-if="!filtered.length" class="arec__none">
      <i class="bi bi-funnel" aria-hidden="true"></i>{{ t(`${KEY}.table.none`) }}
    </p>
    <div v-else class="etw">
      <table class="etbl is-ro is-record" :aria-label="t(`${KEY}.record.title`)">
        <thead>
          <tr>
            <th class="c-time" scope="col">{{ t(`${KEY}.table.cols.time`) }}</th>
            <th class="c-lec" scope="col">{{ t(`${KEY}.table.cols.lecture`) }}</th>
            <th class="c-from" scope="col">{{ t(`${KEY}.table.cols.from`) }}</th>
            <th class="c-dest" scope="col">{{ t(`${KEY}.record.cols.became`) }}</th>
            <th class="c-res" scope="col">{{ t(`${KEY}.record.cols.result`) }}</th>
          </tr>
        </thead>
        <tbody v-for="group in groups" :key="group.date">
          <tr class="etbl__group">
            <th colspan="5" scope="rowgroup">
              <span class="grp">
                <i class="bi bi-calendar-event" aria-hidden="true"></i>
                <b>{{ group.date ? sayDate(group.date) : '—' }}</b>
                <span class="grp__n">{{
                  t(`${KEY}.table.groupCount`, { n: number(group.items.length, locale) })
                }}</span>
              </span>
            </th>
          </tr>
          <tr
            v-for="(item, index) in group.items"
            :key="`${item.session_id}-${index}`"
            class="etbl__row is-static"
            :class="`is-${kindOf(item)}`"
            :style="{ '--i': index }"
          >
            <td class="c-time">
              <b class="time" dir="ltr">{{ item.lecture?.start }}–{{ item.lecture?.end }}</b>
            </td>
            <td class="c-lec">
              <span class="lec">
                <bdi class="lec__code">{{ item.lecture?.course?.code || '—' }}</bdi>
                <span class="lec__name" :title="localName(item.lecture?.course)">{{
                  localName(item.lecture?.course)
                }}</span>
              </span>
              <span class="lec__meta">
                <span v-if="item.lecture?.section">{{ item.lecture.section }}</span>
                <span v-if="item.lecture?.teacher"
                  ><i class="bi bi-person" aria-hidden="true"></i
                  >{{ localName(item.lecture.teacher) }}</span
                >
              </span>
            </td>
            <td class="c-from">
              <span class="from"
                ><i class="bi bi-door-closed" aria-hidden="true"></i
                >{{ item.lecture?.room?.code || '—' }}</span
              >
            </td>
            <td class="c-dest">
              <span class="dest" :class="`is-${item.action}`">
                <span class="dest__icon" aria-hidden="true"
                  ><i :class="ICONS[item.action] || ICONS.failed"></i
                ></span>
                <span class="dest__text">
                  <b
                    >{{ landing(item).main }}
                    <bdi v-if="landing(item).hours" dir="ltr">{{ landing(item).hours }}</bdi></b
                  >
                  <small v-if="landing(item).sub">{{ landing(item).sub }}</small>
                </span>
              </span>
            </td>
            <td class="c-res">
              <span v-if="item.ok" class="res is-ok"
                ><i class="bi bi-check-circle-fill" aria-hidden="true"></i
                >{{ t(`${KEY}.record.done`) }}</span
              >
              <span v-else class="res is-fail" :title="why(item)"
                ><i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i
                >{{ t(`${KEY}.record.notDone`) }}</span
              >
              <small v-if="!item.ok" class="res__why">{{ why(item) }}</small>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <AppPagination
      v-if="filtered.length > pager.pageSize.value"
      :from="pager.from.value"
      :page="pager.page.value"
      :page-size="pager.pageSize.value"
      :to="pager.to.value"
      :total="pager.total.value"
      @update:page="pager.setPage"
      @update:page-size="pager.setPageSize"
    />
  </section>
</template>

<script setup>
/**
 * What an applied plan did, lecture by lecture and day by day: when and what
 * it was, the room it left, where it went (another room at its time, another
 * day and hours, or called off), and whether that was done or why not.
 * Filtered by what became of it, by day and by a search; paged.
 */
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppPagination from '@/components/common/AppPagination.vue'
import { usePagination } from '@/lib/usePagination'
import { KEY, number, shortDate } from '@/features/emergency/lib/emergency'
import { localName } from '@/lib/names'
import { toMinutes } from '@/lib/clock'
import { sayDate } from '@/lib/formats'

const props = defineProps({
  items: { type: Array, default: () => [] },
})

const { t, te, locale } = useI18n()

const KINDS = ['all', 'room', 'move', 'call_off', 'failed']
const ICONS = {
  room: 'bi bi-door-open',
  move: 'bi bi-calendar-event',
  call_off: 'bi bi-x-octagon',
  failed: 'bi bi-exclamation-triangle',
}

const search = ref('')
const day = ref('')
const shown = ref('all')

function kindOf(item) {
  return item.ok ? item.action : 'failed'
}

const counts = computed(() => {
  const out = { all: props.items.length, room: 0, move: 0, call_off: 0, failed: 0 }
  for (const item of props.items) out[kindOf(item)] = (out[kindOf(item)] || 0) + 1
  return out
})

const dayList = computed(() => {
  const seen = new Map()
  for (const item of props.items) {
    const date = item.lecture?.date
    if (date) seen.set(date, (seen.get(date) || 0) + 1)
  }
  return [...seen.entries()]
    .sort(([a], [b]) => a.localeCompare(b))
    .map(([date, n]) => ({ date, n }))
})

const filtered = computed(() => {
  const term = search.value.trim().toLowerCase()
  return props.items
    .filter((item) => {
      if (shown.value !== 'all' && kindOf(item) !== shown.value) return false
      if (day.value && item.lecture?.date !== day.value) return false
      if (!term) return true
      const lecture = item.lecture ?? {}
      return [
        lecture.course?.code,
        localName(lecture.course),
        lecture.section,
        localName(lecture.teacher),
        lecture.room?.code,
        item.to?.room?.code,
      ].some((value) => `${value || ''}`.toLowerCase().includes(term))
    })
    .sort(
      (a, b) =>
        `${a.lecture?.date || ''}`.localeCompare(`${b.lecture?.date || ''}`) ||
        toMinutes(a.lecture?.start) - toMinutes(b.lecture?.start),
    )
})

const pager = usePagination(filtered, { pageSize: 25, storageKey: 'optitime.emergency.pageSize' })
watch([search, day, shown], () => pager.reset())

const groups = computed(() => {
  const out = []
  for (const item of pager.pageItems.value) {
    const date = item.lecture?.date || ''
    const last = out[out.length - 1]
    if (last && last.date === date) last.items.push(item)
    else out.push({ date, items: [item] })
  }
  return out
})

/** Where the lecture went (or was to go). */
function landing(item) {
  if (item.action === 'call_off') return { main: t(`${KEY}.record.calledOff`), hours: '', sub: '' }
  if (!item.to) return { main: '—', hours: '', sub: '' }
  if (item.action === 'room') {
    return { main: item.to.room?.code ?? '', hours: '', sub: t(`${KEY}.dest.sameTime`) }
  }
  return {
    main: shortDate(item.to.date, locale.value),
    hours: `${item.to.start}–${item.to.end}`,
    sub: t(`${KEY}.dest.inRoom`, { room: item.to.room?.code ?? '' }),
  }
}

function why(item) {
  const key = `apiErrors.${item.code}`
  return te(key) ? t(key, item.details || {}) : `${item.code || ''}`
}
</script>

<style scoped src="@/features/emergency/ui/styles/emergency-table.css"></style>
<style scoped>
.arec {
  display: grid;
  gap: 14px;
  padding: 18px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-sm);
}

.arec__head {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  justify-content: space-between;
  gap: 6px 12px;
}

.arec__head h2 {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  font-size: var(--ot-t-base);
  font-weight: 700;
}

.arec__head h2 i {
  color: #059669;
}

.arec__head p {
  margin: 4px 0 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.arec__count {
  padding: 3px 12px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-2);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.arec__tools {
  display: grid;
  gap: 10px;
}

.arec__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.arec__chip {
  --tone: #475569;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 6px 12px;
  border: 1px solid color-mix(in srgb, var(--tone) 26%, var(--ot-border));
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: color-mix(in srgb, var(--tone) 80%, #0f172a);
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.arec__chip.is-room {
  --tone: #059669;
}

.arec__chip.is-move {
  --tone: #7c3aed;
}

.arec__chip.is-call_off {
  --tone: #e11d48;
}

.arec__chip.is-failed {
  --tone: #b45309;
}

.arec__chip.is-on {
  border-color: transparent;
  background: var(--tone);
  color: #fff;
}

.arec__chip-n {
  padding: 0 7px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--tone) 14%, transparent);
  font-variant-numeric: tabular-nums;
}

.arec__chip.is-on .arec__chip-n {
  background: rgba(255, 255, 255, 0.24);
}

.arec__chip:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.arec__find {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.arec__search {
  position: relative;
  flex: 2 1 240px;
  display: flex;
  align-items: center;
}

.arec__search i {
  position: absolute;
  inset-inline-start: 12px;
  font-size: 13px;
  color: var(--ot-text-muted);
}

.arec__search input,
.arec__select select {
  width: 100%;
  height: 40px;
  box-sizing: border-box;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
}

.arec__search input {
  padding-inline: 34px 12px;
}

.arec__select {
  position: relative;
  flex: 1 1 200px;
  display: flex;
}

.arec__select select {
  padding-inline: 12px 32px;
  appearance: none;
}

.arec__select i {
  position: absolute;
  inset-block-start: 50%;
  inset-inline-end: 12px;
  transform: translateY(-50%);
  font-size: 11px;
  color: var(--ot-text-muted);
  pointer-events: none;
}

.arec__search input:focus,
.arec__select select:focus {
  outline: none;
  border-color: #059669;
  box-shadow: 0 0 0 3px color-mix(in srgb, #059669 15%, transparent);
}

.arec__none {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  padding: 12px 14px;
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface-2);
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text-muted);
}

/* The record's own columns. */
.etbl__row.is-static {
  cursor: default;
}

.dest.is-room {
  --tone: #10b981;
}

.dest.is-move {
  --tone: #8b5cf6;
}

.dest.is-call_off {
  --tone: #f43f5e;
}

.etbl__row.is-failed .dest {
  --tone: #d97706;
}

.etbl__row.is-failed .dest__text b {
  text-decoration: line-through;
  text-decoration-thickness: 1px;
}

.c-res {
  width: 150px;
}

.res {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
}

.res.is-ok {
  color: #047857;
}

.res.is-fail {
  color: #b45309;
}

.res__why {
  display: block;
  margin-top: 3px;
  font-size: var(--ot-t-xs);
  color: #92400e;
}

@media (max-width: 760px) {
  .etbl.is-record .etbl__row {
    grid-template-columns: max-content minmax(0, 1fr) max-content;
    grid-template-areas:
      'time . res'
      'lec lec lec'
      'from dest dest';
  }

  .c-res {
    grid-area: res;
    justify-self: end;
    width: auto;
  }

  .arec {
    padding: 14px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .arec__chip {
    transition: none;
  }
}
</style>
