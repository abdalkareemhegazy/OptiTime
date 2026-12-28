<template>
  <div class="mp">
    <!-- Hero -->
    <header class="mh">
      <div class="mh__cover" aria-hidden="true">
        <span class="mh__orb mh__orb--a"></span>
        <span class="mh__orb mh__orb--b"></span>
        <span class="mh__grid"></span>
      </div>

      <div class="mh__body">
        <!-- Three books standing on a tilted shelf -->
        <div class="mh__rig" aria-hidden="true">
          <div class="mh__rig-inner">
            <span class="mh__book mh__book--a"></span>
            <span class="mh__book mh__book--b"></span>
            <span class="mh__book mh__book--c"></span>
          </div>
        </div>

        <div class="mh__text">
          <h1 class="mh__title">{{ t(`${MINE}.title`) }}</h1>
          <p class="mh__subtitle">{{ t(`${MINE}.subtitle`) }}</p>
        </div>
      </div>

      <dl v-if="profile" class="mh__stats">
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

      <section v-else-if="notTeacher" key="none" class="mempty">
        <span class="mempty__icon"><i class="bi bi-person-x" aria-hidden="true"></i></span>
        <h2 class="mempty__title">{{ t(`${MINE}.empty.noProfileTitle`) }}</h2>
        <p class="mempty__text">{{ t(`${MINE}.empty.noProfileText`) }}</p>
      </section>

      <section v-else-if="loadError" key="error" class="mempty">
        <span class="mempty__icon"><i class="bi bi-wifi-off" aria-hidden="true"></i></span>
        <h2 class="mempty__title">{{ t(`${MINE}.empty.errorTitle`) }}</h2>
        <p class="mempty__text">{{ t(loadError) }}</p>
        <AppButton icon="bi bi-arrow-clockwise" @click="retry">
          {{ t(`${KEY}.actions.retry`) }}
        </AppButton>
      </section>

      <div v-else-if="profile" key="body" class="mgrid">
        <div class="mgrid__main">
          <!-- The courses they can teach, and how much they would like each -->
          <section class="panel">
            <header class="panel__head">
              <div>
                <h2 class="panel__title">{{ t(`${MINE}.sections.courses`) }}</h2>
                <p class="panel__hint">{{ t(`${MINE}.sections.coursesHint`) }}</p>
              </div>
            </header>

            <ul v-if="rows.length" class="mcourses">
              <QualifiedCourseRow
                v-for="row in rows"
                :key="row.courseId"
                :disabled="saving"
                mode="own"
                :problem="problems.courses[row.courseId] || ''"
                :row="row"
                @preference="setPreference(row.courseId, $event)"
              />
            </ul>
            <div v-else class="none">
              <span class="none__icon"
                ><i class="bi bi-journal-bookmark" aria-hidden="true"></i
              ></span>
              <strong>{{ t(`${MINE}.empty.coursesTitle`) }}</strong>
              <p>{{ t(`${MINE}.empty.coursesText`) }}</p>
            </div>

            <p v-if="unlistedCodes" class="mnote">
              <i class="bi bi-info-circle" aria-hidden="true"></i>
              <span>{{ t(`${MINE}.unlisted`, { codes: unlistedCodes }) }}</span>
            </p>
          </section>

          <!-- The office, and the hours in it -->
          <section class="panel">
            <header class="panel__head">
              <div>
                <h2 class="panel__title">{{ t(`${MINE}.sections.office`) }}</h2>
                <p class="panel__hint">{{ t(`${MINE}.sections.officeHint`) }}</p>
              </div>
            </header>

            <div class="field">
              <label class="field__label" :for="`${uid}-office`">{{
                t(`${KEY}.fields.officeLocation`)
              }}</label>
              <SettingsInput
                :disabled="saving"
                icon="bi bi-geo-alt"
                :input-id="`${uid}-office`"
                :invalid="Boolean(problems.fields.office_location)"
                :model-value="office.office_location"
                :placeholder="t(`${KEY}.fields.officeLocationPlaceholder`)"
                @update:model-value="setLocation"
              />
              <p v-if="problems.fields.office_location" class="field__error">
                {{ t(`${KEY}.errors.field.${problems.fields.office_location}`) }}
              </p>
            </div>

            <OfficeHoursEditor
              :days="options?.days"
              :disabled="saving"
              :problems="problems.slots"
              :slots="office.office_hours"
              @add="addSlot"
              @change="setSlot"
              @remove="removeSlot"
            />
          </section>
        </div>

        <!-- What the department keeps about them -->
        <aside class="mgrid__side">
          <section class="panel panel--profile">
            <header class="panel__head">
              <div>
                <h2 class="panel__title">{{ t(`${MINE}.sections.profile`) }}</h2>
                <p class="panel__hint">{{ t(`${MINE}.sections.profileHint`) }}</p>
              </div>
            </header>

            <LoadBar
              v-if="weekLoad"
              :max-hours="weekLoad.maxHours"
              :min-hours="weekLoad.minHours"
              :over-by="weekLoad.overBy"
              :planned-hours="weekLoad.plannedHours"
              :ratio="weekLoad.ratio"
              :state="weekLoad.state"
            />

            <dl class="mfacts">
              <div v-for="fact in facts" :key="fact.key" class="mfacts__row">
                <dt><i :class="fact.icon" aria-hidden="true"></i>{{ fact.label }}</dt>
                <dd :class="{ 'is-none': !fact.value }">
                  {{ fact.value || t(`${MINE}.notSet`) }}
                  <small v-if="fact.note">{{ fact.note }}</small>
                </dd>
              </div>
            </dl>
          </section>
        </aside>
      </div>
    </transition>
  </div>

  <!-- Unsaved changes -->
  <transition name="bar">
    <div v-if="dirty" class="savebar">
      <span class="savebar__text">
        <strong>{{
          serverError || (!valid ? t(`${KEY}.status.fix`) : t(`${MINE}.unsaved.title`))
        }}</strong>
        <span>{{ t(`${MINE}.unsaved.text`) }}</span>
      </span>
      <div class="savebar__actions">
        <AppButton :disabled="saving" variant="quiet" @click="reset">
          {{ t(`${MINE}.actions.reset`) }}
        </AppButton>
        <AppButton
          :disabled="!valid"
          icon="bi bi-check2"
          :loading="saving"
          variant="primary"
          @click="save"
        >
          {{ t(`${KEY}.actions.save`) }}
        </AppButton>
      </div>
    </div>
  </transition>
</template>

<script setup>
/**
 * "My teaching profile": what the department keeps about a teacher — rank,
 * degree, specialization, weekly limits, the courses they can teach — to
 * read, and what is theirs to keep: their office and office hours, and how
 * much they would like each course (the assignment of sections weighs it).
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppCountUp from '@/components/common/AppCountUp.vue'
import { KEY } from '@/features/instructors/lib/teachingProfile'
import { useMyTeachingProfile } from '@/features/instructors/model/composables/useMyTeachingProfile'
import LoadBar from '@/features/instructors/ui/components/LoadBar.vue'
import OfficeHoursEditor from '@/features/instructors/ui/components/OfficeHoursEditor.vue'
import QualifiedCourseRow from '@/features/instructors/ui/components/QualifiedCourseRow.vue'
import SettingsInput from '@/features/user-settings/ui/components/SettingsInput.vue'
import { number } from '@/lib/formats'
import { localName } from '@/lib/names'

const MINE = `${KEY}.mine`

const { t, locale } = useI18n()
const uid = `mp-${Math.random().toString(36).slice(2, 8)}`

const {
  loading,
  loadError,
  notTeacher,
  profile,
  options,
  office,
  rows,
  dirty,
  problems,
  valid,
  saving,
  serverError,
  weekLoad,
  usualHours,
  officeHours,
  retry,
  setLocation,
  addSlot,
  removeSlot,
  setSlot,
  setPreference,
  save,
  reset,
} = useMyTeachingProfile()

const statCells = computed(() => {
  const load = weekLoad.value
  const favourites = rows.value.filter((row) => row.preference >= 4).length
  return [
    {
      key: 'courses',
      icon: 'bi bi-journal-bookmark',
      label: t(`${MINE}.stats.courses`),
      value: rows.value.length,
      note: rows.value.length ? t(`${MINE}.stats.coursesNote`, { count: favourites }) : '',
    },
    {
      key: 'hours',
      icon: 'bi bi-clock-history',
      label: t(`${MINE}.stats.hours`),
      value: load?.plannedHours ?? 0,
      note: load ? t(`${MINE}.stats.hoursNote`, { min: load.minHours, max: load.maxHours }) : '',
      tone: load && ['over', 'under'].includes(load.state) ? 'warn' : '',
    },
    {
      key: 'sections',
      icon: 'bi bi-easel',
      label: t(`${MINE}.stats.sections`),
      value: load?.plannedSections ?? 0,
      note: t(`${MINE}.stats.sectionsNote`),
    },
    {
      key: 'office',
      icon: 'bi bi-door-open',
      label: t(`${MINE}.stats.office`),
      value: office.office_hours.length,
      note: office.office_hours.length
        ? t(`${MINE}.stats.officeNote`, { hours: number(officeHours.value, 1) })
        : t(`${MINE}.stats.officeNone`),
    },
  ]
})

const unlistedCodes = computed(() =>
  (profile.value?.unlisted_courses ?? [])
    .map((course) => course.code)
    .filter(Boolean)
    .join(locale.value === 'ar' ? '، ' : ', '),
)

const facts = computed(() => {
  const own = profile.value
  if (!own) return []
  const detail = locale.value === 'ar' ? own.specialization_ar : own.specialization_en
  const department = own.department ? localName(own.department) : ''
  const faculty = own.department?.faculty ? localName(own.department.faculty) : ''
  return [
    {
      key: 'rank',
      icon: 'bi bi-award',
      label: t(`${KEY}.fields.rank`),
      value: own.academic_rank ? t(`${KEY}.ranks.${own.academic_rank}`) : '',
    },
    {
      key: 'degree',
      icon: 'bi bi-patch-check',
      label: t(`${KEY}.fields.degree`),
      value: own.highest_degree ? t(`${KEY}.degrees.${own.highest_degree}`) : '',
    },
    {
      key: 'specialization',
      icon: 'bi bi-bookmark-star',
      label: t(`${KEY}.fields.specialization`),
      value: own.specialization ? localName(own.specialization) : '',
      note: detail || '',
    },
    {
      key: 'department',
      icon: 'bi bi-diagram-3',
      label: t(`${MINE}.facts.department`),
      value: department,
      note: faculty,
    },
    {
      key: 'hours',
      icon: 'bi bi-hourglass-split',
      label: t(`${MINE}.facts.hours`),
      value: t(`${MINE}.facts.hoursValue`, { min: own.min_hours, max: own.max_hours }),
      note: usualHours.value ? t(`${KEY}.fields.rankHint`, usualHours.value) : '',
    },
    {
      key: 'work',
      icon: 'bi bi-briefcase',
      label: t(`${MINE}.facts.work`),
      value: own.is_part_time ? t(`${KEY}.partTime`) : t(`${MINE}.facts.fullTime`),
      note: own.can_proctor ? t(`${MINE}.facts.proctors`) : t(`${MINE}.facts.noProctoring`),
    },
  ]
})
</script>

<style scoped>
.mp {
  display: grid;
  /* An implicit auto column would size to the widest child and never shrink. */
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
  padding-bottom: 96px;
}

@media (max-width: 560px) {
  .mp {
    padding-bottom: 148px;
  }
}

/* ---- Hero ----------------------------------------------------------------------- */

.mh {
  position: relative;
  overflow: hidden;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: linear-gradient(135deg, #ecfdf5, #d1fae5 55%, #a7f3d0);
  box-shadow: var(--ot-shadow-sm);
}

.mh__cover {
  position: absolute;
  inset: 0;
  pointer-events: none;
}

.mh__orb {
  position: absolute;
  border-radius: 50%;
  filter: blur(8px);
}

.mh__orb--a {
  inset-block-start: -120px;
  inset-inline-end: -50px;
  width: 300px;
  height: 300px;
  background: radial-gradient(circle at 35% 35%, rgba(5, 150, 105, 0.2), transparent 70%);
  animation: ot-drift 15s var(--ot-ease-in-out) infinite;
}

.mh__orb--b {
  inset-block-end: -150px;
  inset-inline-start: 16%;
  width: 250px;
  height: 250px;
  background: radial-gradient(circle at 60% 40%, rgba(245, 158, 11, 0.14), transparent 70%);
  animation: ot-drift 19s var(--ot-ease-in-out) infinite reverse;
}

.mh__grid {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(color-mix(in srgb, #047857 8%, transparent) 1px, transparent 1px),
    linear-gradient(90deg, color-mix(in srgb, #047857 8%, transparent) 1px, transparent 1px);
  background-size: 28px 28px;
  mask-image: radial-gradient(circle at 88% 4%, #000, transparent 72%);
}

.mh__body {
  position: relative;
  display: flex;
  align-items: center;
  gap: 20px;
  padding: 22px 26px;
}

/* ---- Three books on a tilted shelf ---------------------------------------------------- */

.mh__rig {
  flex: none;
  width: 92px;
  height: 80px;
  perspective: 620px;
}

.mh__rig-inner {
  position: relative;
  width: 100%;
  height: 100%;
  transform-style: preserve-3d;
  transform: rotateX(52deg) rotateZ(-32deg);
  animation: rig-in 900ms var(--ot-ease-out) backwards;
}

@keyframes rig-in {
  from {
    opacity: 0;
    transform: rotateX(52deg) rotateZ(-32deg) translateZ(-36px);
  }
}

.mh__book {
  position: absolute;
  inset: 0;
  margin: auto;
  width: 22px;
  height: 62px;
  border-radius: 4px 7px 7px 4px;
  box-shadow: 0 12px 22px rgba(4, 120, 87, 0.22);
}

.mh__book--a {
  background: linear-gradient(160deg, #6ee7b7, #059669);
  transform: translateZ(4px) translateX(-28px);
}

.mh__book--b {
  height: 70px;
  background: linear-gradient(160deg, #fde68a, #f59e0b);
  transform: translateZ(14px);
  animation: book-lift 5s var(--ot-ease-in-out) infinite;
}

.mh__book--c {
  background: linear-gradient(160deg, #a7f3d0, #10b981);
  transform: translateZ(4px) translateX(28px);
}

@keyframes book-lift {
  50% {
    transform: translateZ(26px);
  }
}

.mh__text {
  flex: 1;
  min-width: 0;
}

.mh__title {
  margin: 0;
  font-size: var(--ot-t-xl);
  font-weight: 700;
  color: #064e3b;
  letter-spacing: var(--ot-track-tight);
}

.mh__subtitle {
  margin: 5px 0 0;
  max-width: 68ch;
  font-size: var(--ot-t-sm);
  color: #047857;
  line-height: var(--ot-lh-base);
}

/* ---- Stats -------------------------------------------------------------------------- */

.mh__stats {
  position: relative;
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 1px;
  margin: 0;
  border-top: 1px solid color-mix(in srgb, #047857 14%, transparent);
  background: color-mix(in srgb, #047857 14%, transparent);
}

.stat {
  padding: 13px 20px;
  background: color-mix(in srgb, #ecfdf5 82%, transparent);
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
  color: #047857;
}

.stat__label i {
  font-size: 11px;
}

.stat__value {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 2px 7px;
  margin: 3px 0 0;
  font-size: var(--ot-t-lg);
  font-weight: 700;
  color: #064e3b;
  font-variant-numeric: tabular-nums;
}

.stat__value--warn {
  color: #92400e;
}

.stat__value small {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: #047857;
  opacity: 0.85;
}

@media (max-width: 900px) {
  .mh__stats {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 560px) {
  .mh__body {
    padding: 18px;
  }

  .mh__rig {
    display: none;
  }

  .stat {
    padding: 11px 14px;
  }
}

/* ---- The page's two columns --------------------------------------------------------- */

.mgrid {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(280px, 360px);
  align-items: start;
  gap: 16px;
}

.mgrid__main,
.mgrid__side {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
  min-width: 0;
}

.mgrid__side {
  position: sticky;
  top: 16px;
}

@media (max-width: 1100px) {
  .mgrid {
    grid-template-columns: minmax(0, 1fr);
  }

  .mgrid__side {
    position: static;
    order: -1;
  }
}

.panel {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 14px;
  padding: 18px 20px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-sm);
}

.panel__title {
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 600;
  color: var(--ot-text);
}

.panel__hint {
  margin: 3px 0 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  line-height: var(--ot-lh-snug);
}

@media (max-width: 560px) {
  .panel {
    padding: 16px 14px;
  }
}

.mcourses {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.none {
  display: grid;
  justify-items: center;
  gap: 6px;
  padding: 28px 12px;
  border: 1px dashed var(--ot-border-strong);
  border-radius: var(--ot-r-md);
  text-align: center;
}

.none__icon {
  display: grid;
  place-items: center;
  width: 44px;
  height: 44px;
  border-radius: 14px;
  background: color-mix(in srgb, var(--ot-emerald) 12%, transparent);
  color: #047857;
  font-size: 18px;
}

.none strong {
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
}

.none p {
  margin: 0;
  max-width: 52ch;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  line-height: var(--ot-lh-snug);
}

.mnote {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  margin: 0;
  padding: 10px 13px;
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, var(--ot-amber) 9%, var(--ot-surface));
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #92400e;
  line-height: var(--ot-lh-snug);
}

.mnote i {
  margin-top: 1px;
}

.field {
  display: grid;
  gap: 7px;
  min-width: 0;
}

.field__label {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
}

.field__error {
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #be123c;
}

/* ---- What the department keeps -------------------------------------------------------- */

.mfacts {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  margin: 0;
}

.mfacts__row {
  display: grid;
  grid-template-columns: minmax(0, 0.8fr) minmax(0, 1.2fr);
  gap: 10px;
  padding: 10px 0;
  border-top: 1px solid var(--ot-border-soft);
}

.mfacts dt {
  display: flex;
  align-items: center;
  gap: 7px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.mfacts dt i {
  color: #059669;
}

.mfacts dd {
  display: grid;
  gap: 2px;
  margin: 0;
  min-width: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
  overflow-wrap: anywhere;
}

.mfacts dd small {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-faint);
}

.mfacts dd.is-none {
  font-style: italic;
  font-weight: 600;
  color: var(--ot-text-faint);
}

/* ---- Unsaved changes ----------------------------------------------------------------- */

.savebar {
  position: fixed;
  inset-block-end: 16px;
  inset-inline: 24px;
  z-index: 900;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 14px;
  max-width: 720px;
  margin: 0 auto;
  padding: 12px 18px;
  border: 1px solid color-mix(in srgb, var(--ot-emerald) 28%, transparent);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-xl);
}

.savebar__text {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 1px;
  min-width: 0;
}

.savebar__text strong {
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
}

.savebar__text span {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.savebar__actions {
  flex: none;
  display: flex;
  align-items: center;
  gap: 8px;
}

@media (max-width: 560px) {
  .savebar {
    flex-wrap: wrap;
    inset-inline: 12px;
    border-radius: var(--ot-r-lg);
  }

  .savebar__actions {
    flex: 1 0 100%;
    justify-content: flex-end;
  }
}

.bar-enter-active,
.bar-leave-active {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.bar-enter-from,
.bar-leave-to {
  opacity: 0;
  transform: translateY(14px);
}

/* ---- Loading, empty, error -------------------------------------------------------------- */

.skel-stack {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
}

.skel {
  height: 128px;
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

.mempty {
  display: grid;
  justify-items: center;
  gap: 9px;
  padding: 54px 24px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  text-align: center;
}

.mempty__icon {
  display: grid;
  place-items: center;
  width: 56px;
  height: 56px;
  border-radius: 18px;
  background: color-mix(in srgb, var(--ot-emerald) 12%, transparent);
  color: #047857;
  font-size: 22px;
}

.mempty__title {
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 600;
  color: var(--ot-text);
}

.mempty__text {
  margin: 0;
  max-width: 52ch;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
  line-height: var(--ot-lh-base);
}

.swap-enter-active,
.swap-leave-active {
  transition: opacity var(--ot-d-base) var(--ot-ease);
}

.swap-enter-from,
.swap-leave-to {
  opacity: 0;
}

@media (prefers-reduced-motion: reduce) {
  .mh__orb,
  .mh__rig-inner,
  .mh__book--b,
  .stat,
  .skel {
    animation: none;
  }
}
</style>
