<template>
  <section class="mw-panel sp" :aria-label="t(`${KEY}.subjects.title`)">
    <div class="mw-panel__head">
      <h2 class="mw-panel__title">
        <i class="bi bi-journal-bookmark" aria-hidden="true"></i>{{ t(`${KEY}.subjects.title`) }}
      </h2>
      <span class="sp__total" dir="ltr">{{
        t(`${KEY}.subjects.total`, { hours: usualHours })
      }}</span>
    </div>
    <p class="mw-panel__hint">{{ t(`${KEY}.subjects.hint.${role}`) }}</p>

    <ul class="sp__list">
      <li v-for="subject in subjects" :key="subject.key">
        <button
          type="button"
          class="sp__row"
          :class="{
            'is-on': highlight === subject.key,
            'is-dim': highlight && highlight !== subject.key,
          }"
          :style="{ '--hue': subject.hue }"
          :aria-pressed="highlight === subject.key ? 'true' : 'false'"
          @click="emit('toggle', subject.key)"
        >
          <span class="sp__dot" aria-hidden="true"></span>
          <span class="sp__main">
            <span class="sp__name">
              <b dir="ltr">{{ subject.code }}</b>
              <span>{{ nameOf(subject) }}</span>
            </span>
            <span class="sp__parts">
              <span
                v-for="part in subject.parts"
                :key="part.kind"
                class="sp__part"
                :class="`is-${part.kind}`"
              >
                <i
                  :class="part.kind === 'lab' ? 'bi bi-pc-display' : 'bi bi-easel2'"
                  aria-hidden="true"
                ></i>
                {{ t(`${KEY}.kinds.${part.kind}`) }}
                <b dir="ltr">{{ hoursText(part.hours) }}</b>
                <small v-if="part.alternates">{{ t(`${KEY}.subjects.alternate`) }}</small>
              </span>
            </span>
            <span class="sp__bar" aria-hidden="true"
              ><span :style="{ width: `${subject.share}%` }"></span
            ></span>
            <span class="sp__meta">
              <template v-if="role === 'student'">
                <span v-if="subject.teachers.length"
                  ><i class="bi bi-person" aria-hidden="true"></i
                  >{{ subject.teachers.join('، ') }}</span
                >
              </template>
              <template v-else>
                <span
                  ><i class="bi bi-diagram-3" aria-hidden="true"></i
                  >{{ subject.parts.flatMap((part) => part.sections).join('، ') }}</span
                >
                <span v-if="subject.students"
                  ><i class="bi bi-people" aria-hidden="true"></i
                  >{{ t(`${KEY}.subjects.students`, { count: subject.students }) }}</span
                >
              </template>
              <span v-if="showWeek && subject.weekMinutes !== subject.minutes" class="sp__week">
                <i class="bi bi-calendar-week" aria-hidden="true"></i
                >{{ t(`${KEY}.subjects.thisWeek`, { hours: subject.weekHours }) }}
              </span>
            </span>
          </span>
          <span class="sp__hours">
            <b dir="ltr">{{ hoursText(subject.hours) }}</b>
            <small>{{ t(`${KEY}.subjects.perWeek`) }}</small>
          </span>
        </button>
      </li>
    </ul>
  </section>
</template>

<script setup>
/**
 * The person's subjects, each once, with the hours they actually have in it
 * a week — from their own lectures, its lectures and its lab apart — and this
 * week's when a lecture was called off or made up. A subject brings its
 * lectures forward in the week.
 */
import { useI18n } from 'vue-i18n'
import '@/features/coordinator-schedule/ui/styles/my-week.css'

const KEY = 'pages.myWeek'

defineProps({
  subjects: { type: Array, default: () => [] },
  role: { type: String, default: 'student' },
  usualHours: { type: Number, default: 0 },
  highlight: { type: String, default: '' },
  /** This week's hours are said where they differ: only when the week is read from the calendar. */
  showWeek: { type: Boolean, default: true },
})
const emit = defineEmits(['toggle'])

const { t, locale } = useI18n()

function nameOf(subject) {
  return locale.value === 'en' ? subject.nameEn || subject.nameAr : subject.nameAr || subject.nameEn
}

function hoursText(hours) {
  return t(`${KEY}.hours`, { hours })
}
</script>

<style scoped>
.sp__total {
  padding: 3px 10px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--ot-brand-100) 80%, transparent);
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-brand-700);
}

.sp__list {
  display: flex;
  flex-direction: column;
  margin: 0;
  padding: 0;
  list-style: none;
}

.sp__list li + li {
  border-top: 1px solid var(--ot-border-soft);
}

.sp__row {
  --hue: 230;
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) auto;
  align-items: start;
  gap: 10px;
  width: 100%;
  padding: 10px 4px;
  border: 0;
  border-radius: var(--ot-r-md);
  background: transparent;
  font: inherit;
  color: var(--ot-text);
  text-align: start;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    opacity var(--ot-d-fast) var(--ot-ease);
}

.sp__row:hover,
.sp__row.is-on {
  background: hsl(var(--hue) 80% 96%);
}

.sp__row.is-dim {
  opacity: 0.5;
}

.sp__row:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.sp__dot {
  width: 12px;
  height: 12px;
  margin-top: 4px;
  border-radius: 4px;
  background: linear-gradient(135deg, hsl(var(--hue) 75% 62%), hsl(var(--hue) 65% 45%));
  box-shadow: 0 0 0 3px hsl(var(--hue) 80% 92%);
}

.sp__main {
  display: flex;
  flex-direction: column;
  gap: 5px;
  min-width: 0;
}

.sp__name {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 4px 8px;
  font-size: var(--ot-t-sm);
  font-weight: 600;
}

.sp__name b {
  font-family: var(--ot-font-en);
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: hsl(var(--hue) 55% 38%);
}

.sp__parts {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
}

.sp__part {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 1px 8px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--ot-surface-3) 80%, transparent);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.sp__part b {
  font-family: inherit;
  color: var(--ot-text);
}

.sp__part small {
  font-size: var(--ot-t-2xs);
  color: #b45309;
}

.sp__bar {
  height: 5px;
  overflow: hidden;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
}

.sp__bar span {
  display: block;
  height: 100%;
  border-radius: inherit;
  background: linear-gradient(90deg, hsl(var(--hue) 75% 62%), hsl(var(--hue) 65% 45%));
  transition: width 0.6s var(--ot-ease-out);
}

.sp__meta {
  display: flex;
  flex-wrap: wrap;
  gap: 2px 12px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.sp__meta span {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  min-width: 0;
}

.sp__week {
  color: #b45309;
}

.sp__hours {
  display: flex;
  flex-direction: column;
  align-items: center;
  min-width: 58px;
  padding: 6px 8px;
  border-radius: var(--ot-r-md);
  background: hsl(var(--hue) 80% 95%);
}

.sp__hours b {
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: hsl(var(--hue) 55% 30%);
  white-space: nowrap;
}

.sp__hours small {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  white-space: nowrap;
}
</style>
