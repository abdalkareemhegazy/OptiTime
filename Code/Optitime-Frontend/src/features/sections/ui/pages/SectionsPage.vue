<template>
  <div class="sx">
    <!-- Hero -->
    <header class="sh">
      <div class="sh__cover" aria-hidden="true">
        <span class="sh__orb sh__orb--a"></span>
        <span class="sh__orb sh__orb--b"></span>
        <span class="sh__grid">
          <span v-for="n in 12" :key="n" :style="{ '--n': n }"></span>
        </span>
      </div>

      <div class="sh__body">
        <span class="sh__badge" aria-hidden="true"><i class="bi bi-collection-fill"></i></span>
        <div class="sh__text">
          <h1 class="sh__title">{{ t(`${KEY}.title`) }}</h1>
          <p class="sh__subtitle">{{ t(`${KEY}.subtitle`) }}</p>
        </div>

        <div class="sh__actions">
          <label v-if="terms.length > 1" class="sh__term">
            <span class="ot-visually-hidden">{{ t(`${KEY}.term`) }}</span>
            <i class="bi bi-calendar-range" aria-hidden="true"></i>
            <select
              :value="term?.id ?? ''"
              :aria-label="t(`${KEY}.term`)"
              @change="switchTerm($event.target.value)"
            >
              <option v-for="item in terms" :key="item.id" :value="item.id">
                {{ localName(item) }}
              </option>
            </select>
            <i class="bi bi-chevron-down sh__chev" aria-hidden="true"></i>
          </label>
          <AppButton
            v-if="can.create && copyable"
            icon="bi bi-copy"
            :loading="busy === 'copy:all'"
            :disabled="Boolean(busy) && busy !== 'copy:all'"
            @click="batch('copy')"
          >
            {{ t(`${KEY}.actions.copy`, { count: copyable }) }}
          </AppButton>
          <AppButton
            v-if="can.create && missing"
            icon="bi bi-magic"
            :loading="busy === 'plan:all'"
            :disabled="Boolean(busy) && busy !== 'plan:all'"
            variant="primary"
            @click="batch('plan')"
          >
            {{ t(`${KEY}.actions.plan`, { count: missing }) }}
          </AppButton>
        </div>
      </div>

      <dl v-if="term" class="sh__stats">
        <div
          v-for="(stat, index) in statCells"
          :key="stat.key"
          class="stat"
          :style="{ '--s': index }"
        >
          <dt class="stat__label">
            <i :class="stat.icon" aria-hidden="true"></i>
            {{ stat.label }}
          </dt>
          <dd class="stat__value" :class="stat.tone ? `stat__value--${stat.tone}` : ''">
            <AppCountUp :delay="index * 80" :value="stat.value" />
            <small v-if="stat.note">{{ stat.note }}</small>
          </dd>
        </div>
      </dl>
    </header>

    <transition name="swap" mode="out-in">
      <div v-if="loading" key="loading" class="skel-stack" aria-busy="true">
        <div v-for="n in 3" :key="n" class="skel" :style="{ '--i': n }"></div>
      </div>

      <section v-else-if="loadError" key="error" class="oempty">
        <span class="oempty__icon"><i class="bi bi-wifi-off" aria-hidden="true"></i></span>
        <h2 class="oempty__title">{{ t(`${KEY}.empty.errorTitle`) }}</h2>
        <p class="oempty__text">{{ t(loadError) }}</p>
        <AppButton icon="bi bi-arrow-clockwise" @click="reload">
          {{ t(`${KEY}.actions.retry`) }}
        </AppButton>
      </section>

      <section v-else-if="!term" key="noterm" class="oempty">
        <span class="oempty__icon"><i class="bi bi-calendar-x" aria-hidden="true"></i></span>
        <h2 class="oempty__title">{{ t(`${KEY}.empty.noTermTitle`) }}</h2>
        <p class="oempty__text">{{ t(`${KEY}.empty.noTermText`) }}</p>
      </section>

      <div v-else :key="`body-${term.id}`" class="sx__body" :class="{ 'is-busy': turning }">
        <p v-if="closed" class="sx__notice is-closed" role="status">
          <i class="bi bi-lock" aria-hidden="true"></i>
          {{ t(`${KEY}.closedNote`) }}
        </p>

        <!-- Nothing offered in the term -->
        <section v-if="!(data?.courses ?? []).length" class="oempty">
          <span class="oempty__icon"><i class="bi bi-journal-x" aria-hidden="true"></i></span>
          <h2 class="oempty__title">
            {{ t(`${KEY}.empty.noCoursesTitle`, { term: localName(term) }) }}
          </h2>
          <p class="oempty__text">{{ t(`${KEY}.empty.noCoursesText`) }}</p>
          <RouterLink class="sx__link" :to="{ name: 'offerings', query: { semester: term.id } }">
            <i class="bi bi-journal-arrow-up" aria-hidden="true"></i>
            {{ t(`${KEY}.empty.toOfferings`) }}
          </RouterLink>
        </section>

        <template v-else>
          <div class="obar">
            <div class="obar__chips" role="group" :aria-label="t(`${KEY}.filters.label`)">
              <button
                v-for="option in FILTERS"
                :key="option"
                type="button"
                class="chip"
                :class="[`is-${option}`, { 'is-on': filter === option }]"
                :aria-pressed="filter === option ? 'true' : 'false'"
                @click="filter = option"
              >
                {{ t(`${KEY}.filters.${option}`) }}
                <span class="chip__count">{{ chipCounts[option] ?? 0 }}</span>
              </button>
            </div>

            <label class="obar__select">
              <i class="bi bi-layers" aria-hidden="true"></i>
              <select v-model="component" :aria-label="t(`${KEY}.filters.component`)">
                <option value="">{{ t(`${KEY}.filters.allComponents`) }}</option>
                <option v-for="kind in COMPONENTS" :key="kind" :value="kind">
                  {{ t(`${KEY}.components.${kind}`) }}
                </option>
              </select>
              <i class="bi bi-chevron-down obar__chev" aria-hidden="true"></i>
            </label>

            <label v-if="departments.length > 1" class="obar__select">
              <i class="bi bi-diagram-3" aria-hidden="true"></i>
              <select v-model="department" :aria-label="t(`${KEY}.filters.department`)">
                <option value="">{{ t(`${KEY}.filters.allDepartments`) }}</option>
                <GroupedOptions :groups="departmentGroups" />
              </select>
              <i class="bi bi-chevron-down obar__chev" aria-hidden="true"></i>
            </label>

            <label class="obar__search">
              <i class="bi bi-search" aria-hidden="true"></i>
              <input
                v-model="query"
                type="search"
                spellcheck="false"
                :aria-label="t(`${KEY}.search`)"
                :placeholder="t(`${KEY}.search`)"
              />
            </label>
          </div>

          <div v-if="pageItems.length" class="sx__courses">
            <CourseSectionsCard
              v-for="(course, index) in pageItems"
              :key="course.offering_id"
              :busy="busy"
              :can-create="can.create"
              :course="course"
              :index="index"
              @add="(kind) => addSection(course.offering_id, kind)"
              @copy="batch('copy', course.offering_id)"
              @open="openSection"
              @plan="batch('plan', course.offering_id)"
            />
          </div>
          <div v-else class="onone">
            <i class="bi bi-search" aria-hidden="true"></i>
            <p>{{ t(`${KEY}.empty.filtered`) }}</p>
            <AppButton icon="bi bi-x-lg" @click="clearFilters">
              {{ t(`${KEY}.actions.clearFilters`) }}
            </AppButton>
          </div>

          <AppPagination
            v-if="courses.length > pageSize"
            :from="from"
            :page="page"
            :page-size="pageSize"
            :to="to"
            :total="total"
            @update:page="setPage"
            @update:page-size="setPageSize"
          />
        </template>
      </div>
    </transition>
  </div>

  <SectionPanel
    :busy="panel.busy"
    :can-delete="can.delete"
    :can-update="can.update"
    :error="panel.error"
    :form="form"
    :form-errors="formErrors"
    :loading="panel.loading"
    :open="panel.open"
    :picker="picker"
    :section="panelSection"
    :teacher-error="teacherError"
    :teachers="teachers"
    :teachers-dirty="teachersDirty"
    :fields-dirty="fieldsDirty"
    :term="term"
    @add-teacher="addTeacher"
    @cancel="askCancel"
    @close="closeSection"
    @delete="askDelete = true"
    @field="setField"
    @picker-query="setPickerQuery"
    @remove-teacher="removeTeacher"
    @restore="restore"
    @save="saveFields"
    @save-teachers="saveTeachers"
    @status="setStatus"
    @teacher="setTeacher"
  />

  <AppDialog
    :open="cancelDialog.open"
    :title="t(`${KEY}.cancelDialog.title`, { name: panelSection?.section_name ?? '' })"
    @close="cancelDialog.open = false"
  >
    <div class="cd">
      <p class="cd__text">{{ t(`${KEY}.cancelDialog.text`) }}</p>
      <label class="cd__label" for="section-cancel-reason">{{
        t(`${KEY}.cancelDialog.reason`)
      }}</label>
      <textarea
        id="section-cancel-reason"
        v-model="cancelDialog.reason"
        class="cd__input"
        :maxlength="LIMITS.reason"
        rows="3"
      ></textarea>
      <p v-if="cancelDialog.error" class="cd__error" role="alert">{{ cancelDialog.error }}</p>
      <div class="cd__actions">
        <AppButton variant="quiet" @click="cancelDialog.open = false">
          {{ t(`${KEY}.cancelDialog.keep`) }}
        </AppButton>
        <AppButton icon="bi bi-slash-circle" variant="danger" @click="confirmCancel">
          {{ t(`${KEY}.cancelDialog.confirm`) }}
        </AppButton>
      </div>
    </div>
  </AppDialog>

  <AppConfirmDialog
    :cancel-text="t('common.actions.cancel')"
    :confirm-text="t(`${KEY}.deleteDialog.confirm`)"
    :message="t(`${KEY}.deleteDialog.message`)"
    :open="askDelete"
    :title="t(`${KEY}.deleteDialog.title`, { name: panelSection?.section_name ?? '' })"
    @cancel="askDelete = false"
    @confirm="remove"
  />
</template>

<script setup>
/**
 * A term's sections (Phase 6, step 4): each offered course with its sections
 * against those its offering planned; the planned ones made in a go, or last
 * term's copied with their teachers; each section's details, teachers (one
 * primary, co-instructors and assistants, each with a share of the load)
 * and status in a side panel.
 */
import { computed, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppConfirmDialog from '@/components/common/AppConfirmDialog.vue'
import AppCountUp from '@/components/common/AppCountUp.vue'
import AppDialog from '@/components/common/AppDialog.vue'
import AppPagination from '@/components/common/AppPagination.vue'
import GroupedOptions from '@/components/common/GroupedOptions.vue'
import { usePagination } from '@/lib/usePagination'
import { useOptionGroups } from '@/lib/useOptionGroups'
import { COMPONENTS, FILTERS, KEY, LIMITS } from '@/features/sections/lib/sections'
import { useSectionsPage } from '@/features/sections/model/composables/useSectionsPage'
import CourseSectionsCard from '@/features/sections/ui/components/CourseSectionsCard.vue'
import SectionPanel from '@/features/sections/ui/components/SectionPanel.vue'
import { localName } from '@/lib/names'

const { t } = useI18n()

const {
  loading,
  turning,
  loadError,
  data,
  term,
  terms,
  counts,
  closed,
  can,
  busy,
  courses,
  chipCounts,
  departments,
  missing,
  copyable,
  filter,
  component,
  department,
  query,
  reload,
  switchTerm,
  clearFilters,
  batch,
  addSection,
  panel,
  panelSection,
  form,
  formErrors,
  teachers,
  teacherError,
  teachersDirty,
  fieldsDirty,
  picker,
  openSection,
  closeSection,
  setField,
  saveFields,
  setPickerQuery,
  addTeacher,
  setTeacher,
  removeTeacher,
  saveTeachers,
  setStatus,
  cancelDialog,
  askCancel,
  confirmCancel,
  restore,
  askDelete,
  remove,
} = useSectionsPage()

/** The departments under their college, as every department list shows them. */
const { byCollege } = useOptionGroups()
const departmentGroups = computed(() => byCollege(departments.value))

const statCells = computed(() => {
  const c = counts.value
  return [
    {
      key: 'sections',
      icon: 'bi bi-collection',
      label: t(`${KEY}.stats.sections`),
      value: c.sections ?? 0,
      note: t(`${KEY}.stats.split`, {
        theory: c.theory ?? 0,
        lab: c.lab ?? 0,
        tutorial: c.tutorial ?? 0,
      }),
    },
    {
      key: 'seats',
      icon: 'bi bi-grid-3x3-gap',
      label: t(`${KEY}.stats.seats`),
      value: c.seats ?? 0,
    },
    {
      key: 'noTeacher',
      icon: 'bi bi-person-x',
      label: t(`${KEY}.stats.noTeacher`),
      value: c.no_teacher ?? 0,
      tone: c.no_teacher ? 'warn' : '',
    },
    {
      key: 'missing',
      icon: 'bi bi-journal-plus',
      label: t(`${KEY}.stats.missing`),
      value: c.courses_missing ?? 0,
      tone: c.courses_missing ? 'warn' : '',
    },
    {
      key: 'short',
      icon: 'bi bi-exclamation-triangle',
      label: t(`${KEY}.stats.short`),
      value: c.courses_short ?? 0,
      tone: c.courses_short ? 'danger' : '',
    },
  ]
})

/* ---- One page of courses at a time ---------------------------------------------------------- */

const { page, pageSize, total, from, to, pageItems, setPage, setPageSize, reset } = usePagination(
  () => courses.value,
  { pageSize: 25, storageKey: 'sections' },
)

watch([filter, component, department, query, () => term.value?.id], reset)
</script>

<style scoped>
.sx {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
}

.sx__body {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 14px;
  transition: opacity var(--ot-d-fast) var(--ot-ease);
}

.sx__body.is-busy {
  opacity: 0.6;
  pointer-events: none;
}

.sx__notice {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  padding: 10px 14px;
  border-radius: var(--ot-r-md);
  font-size: var(--ot-t-xs);
  font-weight: 600;
}

.sx__notice.is-pending {
  background: color-mix(in srgb, var(--ot-amber) 10%, var(--ot-surface));
  color: #92400e;
}

.sx__notice.is-closed {
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
}

.sx__courses {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 12px;
}

.sx__link {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: #0f766e;
}

/* ---- Hero ------------------------------------------------------------------------------ */

.sh {
  position: relative;
  overflow: hidden;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: linear-gradient(135deg, #f0fdfa, #ccfbf1 55%, #cffafe);
  box-shadow: var(--ot-shadow-sm);
}

.sh__cover {
  position: absolute;
  inset: 0;
  pointer-events: none;
}

.sh__orb {
  position: absolute;
  border-radius: 50%;
  filter: blur(8px);
}

.sh__orb--a {
  inset-block-start: -120px;
  inset-inline-end: -30px;
  width: 280px;
  height: 280px;
  background: radial-gradient(circle at 35% 35%, rgba(13, 148, 136, 0.22), transparent 70%);
  animation: ot-drift 17s var(--ot-ease-in-out) infinite;
}

.sh__orb--b {
  inset-block-end: -140px;
  inset-inline-start: 25%;
  width: 240px;
  height: 240px;
  background: radial-gradient(circle at 60% 40%, rgba(99, 102, 241, 0.12), transparent 70%);
  animation: ot-drift 21s var(--ot-ease-in-out) infinite reverse;
}

/* Sections as tiles in a grid, behind the title. */
.sh__grid {
  position: absolute;
  inset-block-start: 18px;
  inset-inline-end: 24px;
  display: grid;
  grid-template-columns: repeat(4, 14px);
  gap: 6px;
  opacity: 0.45;
}

.sh__grid span {
  width: 14px;
  height: 14px;
  border-radius: 4px;
  background: rgba(13, 148, 136, 0.35);
  animation: tile 2.6s var(--ot-ease-in-out) infinite;
  animation-delay: calc(var(--n) * 120ms);
}

@keyframes tile {
  50% {
    opacity: 0.35;
    transform: scale(0.85);
  }
}

.sh__body {
  position: relative;
  display: flex;
  align-items: center;
  gap: 18px;
  padding: 22px 26px;
}

.sh__badge {
  flex: none;
  display: grid;
  place-items: center;
  width: 64px;
  height: 64px;
  border-radius: 20px;
  background: linear-gradient(135deg, #14b8a6, #0f766e);
  color: #fff;
  font-size: 26px;
  box-shadow: 0 10px 24px -12px rgba(15, 118, 110, 0.7);
}

.sh__text {
  flex: 1;
  min-width: 0;
}

.sh__title {
  margin: 0;
  font-size: var(--ot-t-xl);
  font-weight: 700;
  color: #134e4a;
  letter-spacing: var(--ot-track-tight);
}

.sh__subtitle {
  margin: 5px 0 0;
  max-width: 72ch;
  font-size: var(--ot-t-sm);
  color: #115e59;
  line-height: var(--ot-lh-base);
}

.sh__actions {
  flex: none;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: flex-end;
  gap: 8px;
  max-width: 50%;
}

.sh__term {
  position: relative;
  display: inline-flex;
  align-items: center;
  height: 40px;
  border: 1px solid color-mix(in srgb, #0f766e 25%, transparent);
  border-radius: 12px;
  background: color-mix(in srgb, #fff 80%, transparent);
  color: #0f766e;
}

.sh__term > i:first-of-type {
  padding-inline: 12px 6px;
}

.sh__term select {
  height: 100%;
  padding-inline-end: 30px;
  border: none;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #134e4a;
  appearance: none;
  cursor: pointer;
}

.sh__term select:focus-visible {
  outline: none;
}

.sh__term:focus-within {
  box-shadow: var(--ot-ring);
}

.sh__chev {
  position: absolute;
  inset-inline-end: 11px;
  font-size: 10px;
  pointer-events: none;
}

.sh__stats {
  position: relative;
  display: grid;
  grid-template-columns: repeat(5, minmax(0, 1fr));
  gap: 1px;
  margin: 0;
  border-top: 1px solid color-mix(in srgb, #0f766e 14%, transparent);
  background: color-mix(in srgb, #0f766e 14%, transparent);
}

.stat {
  min-width: 0;
  padding: 13px 20px;
  background: color-mix(in srgb, #f0fdfa 86%, transparent);
  animation: ot-settle 520ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--s) * 70ms + 120ms);
}

.stat__label {
  display: flex;
  align-items: center;
  gap: 6px;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  letter-spacing: var(--ot-track-wide);
  color: #0f766e;
}

.stat__value {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 2px 7px;
  margin: 3px 0 0;
  font-size: var(--ot-t-lg);
  font-weight: 700;
  color: #134e4a;
  font-variant-numeric: tabular-nums;
}

.stat__value--warn {
  color: #92400e;
}

.stat__value--danger {
  color: #be123c;
}

/* The note goes under the figure, so a long one never pushes it out of its cell. */
.stat__value small {
  flex-basis: 100%;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  line-height: var(--ot-lh-tight);
  color: #0f766e;
  opacity: 0.85;
}

@media (max-width: 1100px) {
  .sh__body {
    flex-wrap: wrap;
  }

  .sh__actions {
    max-width: none;
    width: 100%;
    justify-content: flex-start;
  }

  .sh__stats {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }

  .stat:last-child {
    grid-column: span 2;
  }
}

@media (max-width: 560px) {
  .sh__body {
    padding: 18px;
  }

  .sh__badge {
    width: 52px;
    height: 52px;
    border-radius: 16px;
    font-size: 21px;
  }

  .sh__grid {
    display: none;
  }

  .sh__term {
    flex: 1 1 100%;
  }

  .sh__term select {
    flex: 1;
    min-width: 0;
  }

  .sh__actions > :not(.sh__term) {
    flex: 1 1 auto;
  }

  .sh__stats {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .stat {
    padding: 11px 14px;
  }

  .stat:last-child {
    grid-column: 1 / -1;
  }
}

/* ---- Filters -------------------------------------------------------------------------------- */

.obar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px;
  padding: 14px 16px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-sm);
}

.obar__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  flex: 1 1 100%;
}

.chip {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 32px;
  padding: 0 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  color: var(--ot-text-muted);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  cursor: pointer;
}

.chip.is-on {
  border-color: color-mix(in srgb, #0f766e 45%, transparent);
  background: color-mix(in srgb, #14b8a6 10%, var(--ot-surface));
  color: #0f766e;
}

.chip.is-attention.is-on,
.chip.is-no_teacher.is-on {
  border-color: color-mix(in srgb, var(--ot-amber) 60%, transparent);
  background: color-mix(in srgb, var(--ot-amber) 12%, var(--ot-surface));
  color: #92400e;
}

.chip:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.chip__count {
  min-width: 20px;
  padding: 1px 6px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font-size: var(--ot-t-2xs);
  text-align: center;
}

.obar__select,
.obar__search {
  position: relative;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 38px;
  padding-inline-start: 12px;
  border: 1px solid var(--ot-border-strong);
  border-radius: 11px;
  background: var(--ot-surface);
  color: var(--ot-text-faint);
}

.obar__select select {
  height: 100%;
  padding-inline-end: 30px;
  border: none;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
  appearance: none;
  cursor: pointer;
  max-width: 220px;
}

.obar__chev {
  position: absolute;
  inset-inline-end: 11px;
  font-size: 10px;
  pointer-events: none;
}

.obar__search {
  flex: 1 1 200px;
  padding-inline-end: 10px;
}

.obar__search input {
  flex: 1;
  min-width: 0;
  height: 100%;
  border: none;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
  outline: none;
}

.obar__select:focus-within,
.obar__search:focus-within {
  border-color: #0f766e;
}

@media (max-width: 560px) {
  .obar {
    padding: 12px 14px;
  }

  .obar__select,
  .obar__search {
    flex: 1 1 100%;
  }

  .obar__select select {
    flex: 1;
    max-width: none;
  }
}

.onone {
  display: grid;
  justify-items: center;
  gap: 8px;
  padding: 36px 18px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  text-align: center;
  color: var(--ot-text-muted);
}

.onone p {
  margin: 0;
  font-size: var(--ot-t-sm);
}

/* ---- The cancel dialog --------------------------------------------------------------------- */

.cd {
  display: grid;
  gap: 8px;
}

.cd__text {
  margin: 0;
  font-size: var(--ot-t-sm);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}

.cd__label {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.cd__input {
  width: 100%;
  padding: 9px 12px;
  border: 1px solid var(--ot-border-strong);
  border-radius: 11px;
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
  resize: vertical;
}

.cd__input:focus {
  outline: none;
  border-color: #14b8a6;
  box-shadow: var(--ot-ring);
}

.cd__actions {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
  margin-top: 4px;
}

.cd__error {
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #be123c;
}

/* ---- Loading and empty ---------------------------------------------------------------------- */

.skel-stack {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
}

.skel {
  height: 140px;
  border-radius: var(--ot-r-xl);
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

.oempty {
  display: grid;
  justify-items: center;
  gap: 9px;
  padding: 54px 24px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  text-align: center;
}

.oempty__icon {
  display: grid;
  place-items: center;
  width: 54px;
  height: 54px;
  border-radius: 50%;
  background: var(--ot-surface-3);
  color: var(--ot-text-faint);
  font-size: 21px;
}

.oempty__title {
  margin: 4px 0 0;
  font-size: var(--ot-t-md);
  font-weight: 600;
  color: var(--ot-text);
}

.oempty__text {
  margin: 0 0 6px;
  max-width: 50ch;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
  line-height: var(--ot-lh-base);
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
  transform: translateY(6px);
}

@media (prefers-reduced-motion: reduce) {
  .sh__orb,
  .sh__grid span,
  .stat,
  .skel {
    animation: none;
  }
}
</style>
