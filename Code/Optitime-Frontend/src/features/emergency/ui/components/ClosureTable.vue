<template>
  <div class="etw">
    <table class="etbl" :class="{ 'is-ro': readOnly }" :aria-label="t(`${KEY}.table.label`)">
      <thead>
        <tr>
          <th v-if="!readOnly" class="c-check" scope="col">
            <input
              type="checkbox"
              class="etbl__box"
              :aria-label="t(`${KEY}.table.selectAll`)"
              :checked="selection === 'all'"
              :indeterminate.prop="selection === 'some'"
              @change="$emit('toggle-all')"
            />
          </th>
          <th class="c-time" scope="col" :aria-sort="ariaSort('time')">
            <button
              type="button"
              class="etbl__sort"
              :class="{ 'is-on': sort.key === 'time' }"
              @click="$emit('sort', 'time')"
            >
              {{ t(`${KEY}.table.cols.time`) }}<i :class="sortIcon('time')" aria-hidden="true"></i>
            </button>
          </th>
          <th class="c-lec" scope="col">{{ t(`${KEY}.table.cols.lecture`) }}</th>
          <th class="c-num" scope="col" :aria-sort="ariaSort('students')">
            <button
              type="button"
              class="etbl__sort"
              :class="{ 'is-on': sort.key === 'students' }"
              @click="$emit('sort', 'students')"
            >
              {{ t(`${KEY}.table.cols.students`)
              }}<i :class="sortIcon('students')" aria-hidden="true"></i>
            </button>
          </th>
          <th class="c-from" scope="col">{{ t(`${KEY}.table.cols.from`) }}</th>
          <th class="c-dest" scope="col">{{ t(`${KEY}.table.cols.to`) }}</th>
          <th class="c-fit" scope="col" :aria-sort="ariaSort('fit')">
            <button
              type="button"
              class="etbl__sort"
              :class="{ 'is-on': sort.key === 'fit' }"
              @click="$emit('sort', 'fit')"
            >
              {{ t(`${KEY}.table.cols.fit`) }}<i :class="sortIcon('fit')" aria-hidden="true"></i>
            </button>
          </th>
        </tr>
      </thead>

      <tbody v-for="group in groups" :key="group.date">
        <tr class="etbl__group">
          <th :colspan="readOnly ? 6 : 7" scope="rowgroup">
            <span class="grp">
              <i class="bi bi-calendar-event" aria-hidden="true"></i>
              <b>{{ sayDate(group.date) }}</b>
              <span class="grp__n">{{
                t(`${KEY}.table.groupCount`, {
                  n: number(dayCounts[group.date] ?? group.items.length, locale),
                })
              }}</span>
            </span>
          </th>
        </tr>
        <tr
          v-for="(item, index) in group.items"
          :key="item.row.sitting.id"
          class="etbl__row"
          :class="[`is-${item.dest.outcome}`, { 'is-selected': selected.has(item.row.sitting.id) }]"
          :style="{ '--i': index }"
          @click="$emit('open', item.row.sitting.id)"
        >
          <td v-if="!readOnly" class="c-check" @click.stop>
            <input
              type="checkbox"
              class="etbl__box"
              :aria-label="
                t(`${KEY}.table.select`, { course: item.row.sitting.course?.code || '' })
              "
              :checked="selected.has(item.row.sitting.id)"
              @change="$emit('toggle', item.row.sitting.id)"
            />
          </td>
          <td class="c-time">
            <b class="time" dir="ltr">{{ item.row.sitting.start }}–{{ item.row.sitting.end }}</b>
          </td>
          <td class="c-lec">
            <span class="lec">
              <bdi class="lec__code">{{ item.row.sitting.course?.code }}</bdi>
              <span class="lec__name" :title="localName(item.row.sitting.course)">{{
                localName(item.row.sitting.course)
              }}</span>
            </span>
            <span class="lec__meta">
              <span v-if="item.row.sitting.section">{{ item.row.sitting.section }}</span>
              <span v-if="item.row.sitting.teacher"
                ><i class="bi bi-person" aria-hidden="true"></i
                >{{ localName(item.row.sitting.teacher) }}</span
              >
            </span>
          </td>
          <td class="c-num">
            <span class="num" :title="t(`${KEY}.table.students`, { n: item.row.sitting.size })"
              ><i class="bi bi-people" aria-hidden="true"></i
              >{{ number(item.row.sitting.size, locale) }}</span
            >
          </td>
          <td class="c-from">
            <span class="from"
              ><i class="bi bi-door-closed" aria-hidden="true"></i
              >{{ item.row.sitting.room?.code || '—' }}</span
            >
          </td>
          <td class="c-dest">
            <button
              type="button"
              class="dest"
              :aria-label="
                t(`${KEY}.table.change`, {
                  course: item.row.sitting.course?.code || '',
                  now: `${item.dest.main} ${item.dest.hours}`.trim(),
                })
              "
              @click.stop="$emit('open', item.row.sitting.id)"
            >
              <span class="dest__icon" aria-hidden="true"
                ><i :class="OUTCOME_ICONS[item.dest.outcome]"></i
              ></span>
              <span class="dest__text">
                <b
                  >{{ item.dest.main }}
                  <bdi v-if="item.dest.hours" dir="ltr">{{ item.dest.hours }}</bdi></b
                >
                <small v-if="item.dest.sub">{{ item.dest.sub }}</small>
              </span>
              <i v-if="!readOnly" class="bi bi-chevron-down dest__chev" aria-hidden="true"></i>
            </button>
            <small v-if="!item.row.options?.length" class="dest__warn">
              <i class="bi bi-exclamation-triangle" aria-hidden="true"></i
              >{{ t(`${KEY}.dest.nowhere`) }}
            </small>
            <small v-else-if="item.busy" class="dest__warn">
              <i class="bi bi-exclamation-triangle" aria-hidden="true"></i
              >{{ t(`${KEY}.row.studentsBusy`, { n: number(item.busy, locale) }) }}
            </small>
          </td>
          <td class="c-fit">
            <span
              v-if="item.dest.place"
              class="fit"
              :class="`is-${fitBand(item.dest.place.score)}`"
              :title="t(`${KEY}.table.fitTitle`, { n: item.dest.place.score })"
            >
              <span class="fit__track" aria-hidden="true"
                ><span class="fit__bar" :style="{ inlineSize: `${item.dest.place.score}%` }"></span
              ></span>
              <b>{{ item.dest.place.score }}</b>
            </span>
            <span v-else class="fit is-none" aria-hidden="true">—</span>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>

<script setup>
/**
 * A plan's lectures as a table, grouped by day: when, what (code, name,
 * section, teacher), how many attend, the closed room it leaves, where it
 * goes (another room at its time, another day and hours, called off, or
 * left), and how well that fits. Rows are ticked for one decision together;
 * a row (or its destination) opens every place offered for it.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  KEY,
  OUTCOME_ICONS,
  destinationOf,
  fitBand,
  number,
} from '@/features/emergency/lib/emergency'
import { localName } from '@/lib/names'
import { sayDate } from '@/lib/formats'

const props = defineProps({
  /** The lectures on this page, sorted, days together. */
  rows: { type: Array, default: () => [] },
  choices: { type: Object, default: () => ({}) },
  /** The ids ticked (a reactive Set). */
  selected: { type: Object, required: true },
  /** `none`, `some` or `all` of the lectures shown are ticked. */
  selection: { type: String, default: 'none' },
  sort: { type: Object, default: () => ({ key: 'time', dir: 'asc' }) },
  /** How many lectures each day holds under the filters (a day can run over pages). */
  dayCounts: { type: Object, default: () => ({}) },
  readOnly: { type: Boolean, default: false },
})

defineEmits(['open', 'toggle', 'toggle-all', 'sort'])
const { t, locale } = useI18n()

const groups = computed(() => {
  const out = []
  for (const row of props.rows) {
    const choice = props.choices[row.sitting.id]
    const dest = destinationOf(row, choice, t, locale.value)
    const item = {
      row,
      dest,
      busy: dest.place?.kind === 'move' ? Number(dest.place.impact?.students_busy) || 0 : 0,
    }
    const last = out[out.length - 1]
    if (last && last.date === row.sitting.date) last.items.push(item)
    else out.push({ date: row.sitting.date, items: [item] })
  }
  return out
})

function sortIcon(key) {
  if (props.sort.key !== key) return 'bi bi-arrow-down-up'
  return props.sort.dir === 'asc' ? 'bi bi-sort-up' : 'bi bi-sort-down'
}

function ariaSort(key) {
  if (props.sort.key !== key) return 'none'
  return props.sort.dir === 'asc' ? 'ascending' : 'descending'
}
</script>

<style scoped src="@/features/emergency/ui/styles/emergency-table.css"></style>
