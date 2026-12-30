<template>
  <div class="qp tl">
    <!-- Hero -->
    <header class="qh tl__hero">
      <div class="qh__cover" aria-hidden="true">
        <span class="qh__orb qh__orb--a"></span>
        <span class="qh__orb qh__orb--b"></span>
        <span class="qh__mesh"></span>
      </div>
      <div class="qh__body">
        <div class="qh__rig" aria-hidden="true">
          <div class="qh__rig-inner">
            <span class="qh__box qh__box--base"></span>
            <span class="qh__box qh__box--top">
              <i class="bi bi-speedometer2 qh__face"></i>
            </span>
          </div>
        </div>
        <div class="qh__text">
          <h1 class="qh__title">{{ t(`${KEY}.title`) }}</h1>
          <p class="qh__subtitle">{{ t(`${KEY}.subtitle`) }}</p>
        </div>
        <div class="qh__actions">
          <button
            type="button"
            class="tl__excel"
            :disabled="exporting || !sorted.length"
            @click="exportExcel"
          >
            <span v-if="exporting" class="ot-spinner" aria-hidden="true"></span>
            <i v-else class="bi bi-file-earmark-spreadsheet" aria-hidden="true"></i>
            {{ t(`${KEY}.excel.button`) }}
          </button>
        </div>
      </div>
      <dl v-if="data" class="qh__stats tl__stats">
        <div v-for="(stat, index) in stats" :key="stat.key" class="stat" :style="{ '--s': index }">
          <dt class="stat__label">
            <i :class="stat.icon" aria-hidden="true"></i>{{ t(`${KEY}.stats.${stat.key}`) }}
          </dt>
          <dd class="stat__value" :class="stat.tone ? `stat__value--${stat.tone}` : ''">
            <AppCountUp :delay="index * 70" :value="stat.value" />
            <small v-if="stat.unit">{{ stat.unit }}</small>
          </dd>
        </div>
      </dl>
    </header>

    <!-- What is read: the unit, the term, and which teachers -->
    <section class="tl__tools">
      <div class="tl__pickers">
        <label class="fld">
          <span class="fld__label">{{ t(`${KEY}.filters.unit`) }}</span>
          <span class="fld__control">
            <i class="bi bi-diagram-3" aria-hidden="true"></i>
            <select :value="choice.unit" @change="pick({ unit: $event.target.value })">
              <option v-if="data?.global" value="all">{{ t(`${KEY}.units.all`) }}</option>
              <optgroup
                v-for="faculty in data?.units ?? []"
                :key="faculty.id"
                :label="localName(faculty)"
              >
                <option v-if="faculty.whole" :value="`f:${faculty.id}`">
                  {{ t(`${KEY}.units.wholeFaculty`, { name: localName(faculty) }) }}
                </option>
                <option
                  v-for="department in faculty.departments"
                  :key="department.id"
                  :value="`d:${department.id}`"
                >
                  {{ localName(department) }}
                </option>
              </optgroup>
            </select>
            <i class="bi bi-chevron-down fld__chev" aria-hidden="true"></i>
          </span>
        </label>
        <label class="fld">
          <span class="fld__label">{{ t(`${KEY}.filters.term`) }}</span>
          <span class="fld__control">
            <i class="bi bi-calendar3" aria-hidden="true"></i>
            <select :value="choice.term" @change="pick({ term: $event.target.value })">
              <option v-for="item in terms" :key="item.id" :value="item.id">
                {{ localName(item) }}
              </option>
            </select>
            <i class="bi bi-chevron-down fld__chev" aria-hidden="true"></i>
          </span>
        </label>
      </div>
      <label class="tl__search">
        <i class="bi bi-search" aria-hidden="true"></i>
        <input
          v-model="search"
          type="search"
          :aria-label="t(`${KEY}.filters.search`)"
          :placeholder="t(`${KEY}.filters.search`)"
        />
      </label>
      <div class="tl__statuses" role="group" :aria-label="t(`${KEY}.filters.status`)">
        <button
          v-for="option in ['all', ...STATUS_ORDER]"
          :key="option"
          type="button"
          class="tl__status"
          :class="[
            `is-${option}`,
            { 'is-on': status === option, 'is-zero': option !== 'all' && !statusCounts[option] },
          ]"
          :aria-pressed="status === option ? 'true' : 'false'"
          @click="status = option"
        >
          <i v-if="option !== 'all'" :class="STATUS_ICONS[option]" aria-hidden="true"></i>
          {{ t(`${KEY}.statuses.${option}`) }}
          <span class="tl__status-n">{{ number(statusCounts[option] || 0) }}</span>
        </button>
      </div>
    </section>

    <p v-if="data && data.term && !published" class="tl__note">
      <i class="bi bi-info-circle" aria-hidden="true"></i>{{ t(`${KEY}.notPublished`) }}
    </p>
    <p v-if="data?.totals?.unassigned_sections" class="tl__note is-warn">
      <i class="bi bi-person-dash" aria-hidden="true"></i>
      {{
        t(`${KEY}.unassigned`, {
          n: number(data.totals.unassigned_sections),
          h: hoursText(data.totals.unassigned_minutes),
        })
      }}
    </p>

    <section v-if="error" class="qempty" role="alert">
      <span class="qempty__icon"><i class="bi bi-wifi-off" aria-hidden="true"></i></span>
      <p class="qempty__text">{{ error }}</p>
      <button type="button" class="tl__retry" @click="reload">
        <i class="bi bi-arrow-clockwise" aria-hidden="true"></i>{{ t(`${KEY}.retry`) }}
      </button>
    </section>

    <section v-else-if="loading" class="tl__wait" aria-busy="true">
      <span v-for="n in 5" :key="n" class="tl__skel" :style="{ '--i': n }"></span>
    </section>

    <section v-else-if="data && !data.term" class="qempty">
      <span class="qempty__icon"><i class="bi bi-calendar-x" aria-hidden="true"></i></span>
      <h2 class="qempty__title">{{ t(`${KEY}.noTerm`) }}</h2>
    </section>

    <section v-else-if="data && !rows.length" class="qempty">
      <span class="qempty__icon"><i class="bi bi-people" aria-hidden="true"></i></span>
      <h2 class="qempty__title">{{ t(`${KEY}.empty.title`) }}</h2>
      <p class="qempty__text">{{ t(`${KEY}.empty.text`) }}</p>
    </section>

    <!-- The teachers, the furthest from their limits first -->
    <section v-else-if="data" class="tl__list" :aria-busy="turning ? 'true' : 'false'">
      <header class="tl__list-head">
        <h2>
          <i class="bi bi-people" aria-hidden="true"></i>{{ unitLabel }}
          <small v-if="termTitle">{{ termTitle }}</small>
        </h2>
        <ul class="tl__legend" :aria-label="t(`${KEY}.legend.label`)">
          <li><span class="is-band" aria-hidden="true"></span>{{ t(`${KEY}.legend.band`) }}</li>
          <li><span class="is-bar" aria-hidden="true"></span>{{ t(`${KEY}.legend.bar`) }}</li>
          <li v-if="published">
            <span class="is-tick" aria-hidden="true"></span>{{ t(`${KEY}.legend.tick`) }}
          </li>
        </ul>
      </header>

      <p v-if="!filtered.length" class="tl__none">
        <i class="bi bi-funnel" aria-hidden="true"></i>{{ t(`${KEY}.table.none`) }}
      </p>
      <div v-else class="ltw">
        <table class="ltbl" :aria-label="t(`${KEY}.table.label`)">
          <thead>
            <tr>
              <th class="c-who" scope="col" :aria-sort="ariaSort('name')">
                <button
                  type="button"
                  class="ltbl__sort"
                  :class="{ 'is-on': sort.key === 'name' }"
                  @click="sortBy('name')"
                >
                  {{ t(`${KEY}.table.teacher`)
                  }}<i :class="sortIcon('name')" aria-hidden="true"></i>
                </button>
              </th>
              <th class="c-dept" scope="col">{{ t(`${KEY}.table.department`) }}</th>
              <th class="c-load" scope="col" :aria-sort="ariaSort('load')">
                <button
                  type="button"
                  class="ltbl__sort"
                  :class="{ 'is-on': sort.key === 'load' }"
                  @click="sortBy('load')"
                >
                  {{ t(`${KEY}.table.load`) }}<i :class="sortIcon('load')" aria-hidden="true"></i>
                </button>
              </th>
              <th v-if="published" class="c-num" scope="col">
                {{ t(`${KEY}.table.scheduled`) }}
              </th>
              <th class="c-num" scope="col" :aria-sort="ariaSort('sections')">
                <button
                  type="button"
                  class="ltbl__sort"
                  :class="{ 'is-on': sort.key === 'sections' }"
                  @click="sortBy('sections')"
                >
                  {{ t(`${KEY}.table.sections`)
                  }}<i :class="sortIcon('sections')" aria-hidden="true"></i>
                </button>
              </th>
              <th class="c-state" scope="col" :aria-sort="ariaSort('status')">
                <button
                  type="button"
                  class="ltbl__sort"
                  :class="{ 'is-on': sort.key === 'status' }"
                  @click="sortBy('status')"
                >
                  {{ t(`${KEY}.table.status`)
                  }}<i :class="sortIcon('status')" aria-hidden="true"></i>
                </button>
              </th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="(row, index) in pager.pageItems.value"
              :key="row.id"
              class="ltbl__row"
              :class="`is-${row.status}`"
              :style="{ '--i': index }"
              tabindex="0"
              @click="openTeacher(row.id)"
              @keydown.enter="openTeacher(row.id)"
            >
              <td class="c-who">
                <span class="who">
                  <span class="who__avatar" aria-hidden="true">{{ initials(row) }}</span>
                  <span class="who__text">
                    <b>{{ localName(row) }}</b>
                    <small>
                      <span v-if="row.rank">{{
                        t(`pages.teachingProfile.ranks.${row.rank}`)
                      }}</span>
                      <span v-if="row.part_time" class="is-part">{{ t(`${KEY}.partTime`) }}</span>
                      <span v-if="!row.active" class="is-gone">{{ t(`${KEY}.inactive`) }}</span>
                    </small>
                  </span>
                </span>
              </td>
              <td class="c-dept">
                <span class="dept" :title="localName(row.department)">{{
                  row.department?.code || '—'
                }}</span>
              </td>
              <td class="c-load">
                <LoadBar
                  :load="row.load"
                  :max="row.limits?.max ?? null"
                  :min="row.limits?.min ?? null"
                  :scale="scaleMinutes"
                  :scheduled="row.scheduled_minutes ?? null"
                  :status="row.status"
                />
              </td>
              <td v-if="published" class="c-num">
                <span class="num">{{ hoursText(row.scheduled_minutes) }}</span>
                <small v-if="row.unplaced" class="num__warn">{{
                  t(`${KEY}.table.unplaced`, { n: hoursText(row.unplaced) })
                }}</small>
              </td>
              <td class="c-num">
                <span class="num">{{ number(row.sections) }}</span>
              </td>
              <td class="c-state">
                <span class="state" :class="`is-${row.status}`">
                  <i :class="STATUS_ICONS[row.status]" aria-hidden="true"></i
                  >{{ t(`${KEY}.statuses.${row.status}`) }}
                </span>
                <small v-if="row.gap" class="state__gap">{{
                  row.gap > 0
                    ? t(`${KEY}.table.overBy`, { n: hoursText(row.gap) })
                    : t(`${KEY}.table.shortBy`, { n: hoursText(-row.gap) })
                }}</small>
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
  </div>

  <AppSidePanel
    :close-label="t(`${KEY}.panel.close`)"
    :eyebrow="t(`${KEY}.panel.eyebrow`)"
    icon="bi bi-person-workspace"
    :open="panel.open"
    :title="panelRow ? localName(panelRow) : localName(panel.data?.teacher)"
    tone="violet"
    @close="panel.open = false"
  >
    <TeacherLoadPanel
      :data="panel.data"
      :error="panel.error"
      :loading="panel.loading"
      :scale="scaleMinutes"
    />
  </AppSidePanel>
</template>

<script setup>
/**
 * Teaching loads (Phase 6, step 10): the teachers of a department, a faculty
 * or the whole institution, as far as the person reaches, each with their
 * week against the least and most their profile sets — the hours their
 * sections take, and the hours the published timetable places — the furthest
 * from their limits first; searched, filtered by status, sorted, paged; one
 * teacher's sections in a side panel; the list to Excel.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppCountUp from '@/components/common/AppCountUp.vue'
import AppPagination from '@/components/common/AppPagination.vue'
import AppSidePanel from '@/components/common/AppSidePanel.vue'
import {
  STATUS_ORDER,
  useTeachingLoadsPage,
} from '@/features/teaching-loads/model/composables/useTeachingLoadsPage'
import LoadBar from '@/features/teaching-loads/ui/components/LoadBar.vue'
import TeacherLoadPanel from '@/features/teaching-loads/ui/components/TeacherLoadPanel.vue'
import { number } from '@/lib/formats'
import { localName } from '@/lib/names'
import { hoursOf } from '@/lib/clock'

const { t } = useI18n()
const {
  KEY,
  data,
  loading,
  turning,
  error,
  choice,
  pick,
  terms,
  termTitle,
  unitLabel,
  published,
  rows,
  statusCounts,
  search,
  status,
  sort,
  sortBy,
  filtered,
  sorted,
  pager,
  scaleMinutes,
  panel,
  panelRow,
  openTeacher,
  exporting,
  exportExcel,
  reload,
} = useTeachingLoadsPage()

const STATUS_ICONS = {
  over: 'bi bi-arrow-up-circle-fill',
  under: 'bi bi-arrow-down-circle-fill',
  within: 'bi bi-check-circle-fill',
  unset: 'bi bi-dash-circle',
}

function hoursText(minutes) {
  return t(`${KEY}.units.hours`, { n: number(hoursOf(minutes)) })
}

function initials(row) {
  const name = localName(row)
    .replace(/^(د|م|أ)\.\s*/u, '')
    .replace(/^(Dr|Eng|Ms|Mr|Mrs)\.\s*/i, '')
  const parts = name.split(/\s+/).filter(Boolean)
  return (
    parts
      .slice(0, 2)
      .map((part) => part[0])
      .join('')
      .toUpperCase() || '—'
  )
}

const stats = computed(() => {
  const totals = data.value?.totals ?? {}
  return [
    { key: 'teachers', icon: 'bi bi-people', value: Number(totals.teachers) || 0 },
    {
      key: 'over',
      icon: 'bi bi-arrow-up-circle',
      value: Number(totals.over) || 0,
      tone: totals.over ? 'warn' : '',
    },
    { key: 'under', icon: 'bi bi-arrow-down-circle', value: Number(totals.under) || 0 },
    { key: 'within', icon: 'bi bi-check-circle', value: Number(totals.within) || 0 },
    {
      key: 'hours',
      icon: 'bi bi-hourglass-split',
      value: Math.round(hoursOf(totals.assigned_minutes)),
    },
    {
      key: 'unassigned',
      icon: 'bi bi-person-dash',
      value: Number(totals.unassigned_sections) || 0,
      tone: totals.unassigned_sections ? 'warn' : '',
    },
  ]
})

function sortIcon(key) {
  if (sort.key !== key) return 'bi bi-arrow-down-up'
  return sort.dir === 'asc' ? 'bi bi-sort-up' : 'bi bi-sort-down'
}

function ariaSort(key) {
  if (sort.key !== key) return 'none'
  return sort.dir === 'asc' ? 'ascending' : 'descending'
}
</script>

<style scoped src="@/features/room-bookings/ui/styles/bookings-page.css"></style>
<style scoped src="@/features/room-bookings/ui/styles/room-finder.css"></style>
<style scoped src="@/features/teaching-loads/ui/styles/teaching-loads-page.css"></style>
