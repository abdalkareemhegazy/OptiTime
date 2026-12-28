<template>
  <div class="vq">
    <p class="vq__hint">{{ t(`${KEY}.quality.hint`) }}</p>

    <div v-if="loading && !data" class="vq__wait" aria-busy="true">
      <span v-for="n in 3" :key="n" class="vq__block" :style="{ '--i': n }"></span>
    </div>

    <div v-else-if="error && !data" class="vq__fail" role="alert">
      <i class="bi bi-wifi-off" aria-hidden="true"></i>
      <p>{{ error }}</p>
      <AppButton icon="bi bi-arrow-clockwise" @click="$emit('retry')">
        {{ t(`${KEY}.actions.retry`) }}
      </AppButton>
    </div>

    <template v-else-if="data">
      <QualityCard
        v-if="data.quality"
        :names="names"
        :quality="data.quality"
        :title="t(`${KEY}.quality.title`)"
      >
        <template #lead>
          <p class="vq__when">
            <i class="bi bi-clock-history" aria-hidden="true"></i>
            {{ t(`${KEY}.quality.checkedAt`, { when: shortDateTime(data.checkedAt) }) }}
          </p>
        </template>
      </QualityCard>
      <section v-else class="vq__empty">
        <i class="bi bi-calendar2-x" aria-hidden="true"></i>
        <p>{{ t(`${KEY}.quality.empty`) }}</p>
      </section>

      <AppButton
        v-if="canCheck"
        class="vq__again"
        icon="bi bi-arrow-repeat"
        :loading="checking"
        variant="ghost"
        @click="$emit('check')"
      >
        {{ t(`${KEY}.quality.again`) }}
      </AppButton>

      <div class="vq__list">
        <ConflictCenter
          :can-decide="data.canDecide"
          :can-reveal="canOpen"
          :checking="checking"
          :day-name="(day) => dayName(day, locale)"
          :ignore="ignore"
          :items="items"
          :restore="restore"
          @reveal="(id) => $emit('reveal', id)"
        />
      </div>
    </template>
  </div>
</template>

<script setup>
/**
 * A version's quality and conflicts in its panel (Phase 6, step 8): the score
 * out of 100 with each of the eight soft rules, and every conflict typed and
 * in words, hard ones first. Whoever may change the version sets a soft one
 * aside with a reason, or brings it back; a lecture named opens where it can
 * be seen.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import { conflictSentence } from '@/features/coordinator-schedule/lib/conflictText'
import { dayName } from '@/features/coordinator-schedule/lib/scheduleBoard'
import ConflictCenter from '@/features/coordinator-schedule/ui/studio/ConflictCenter.vue'
import QualityCard from '@/features/coordinator-schedule/ui/studio/QualityCard.vue'
import { KEY } from '@/features/schedule-versions/lib/versions'
import { shortDateTime } from '@/lib/formats'

const props = defineProps({
  /** As `scheduleVersionsService.conflicts` reads them; null until loaded. */
  data: { type: Object, default: null },
  loading: { type: Boolean, default: false },
  checking: { type: Boolean, default: false },
  /** Why they could not be loaded, in words. */
  error: { type: String, default: '' },
  /** The version can be checked again here. */
  canCheck: { type: Boolean, default: false },
  /** A lecture can be opened where it is seen (the board or the approvals page). */
  canOpen: { type: Boolean, default: false },
  /** fn(conflict, reason) → Promise */
  ignore: { type: Function, default: null },
  /** fn(conflict) → Promise */
  restore: { type: Function, default: null },
})

defineEmits(['check', 'retry', 'reveal'])

const { t, te, locale } = useI18n()

function localName(ar, en, fallback = '—') {
  const first = locale.value === 'en' ? en || ar : ar || en
  return String(first ?? '').trim() || fallback
}

/** The names behind the ids the server lists, from what it sent with them. */
const names = computed(() => {
  const known = props.data?.names ?? { lectures: {}, rooms: {}, teachers: {} }
  return {
    t,
    locale: locale.value,
    lecture: (id) => {
      const lecture = known.lectures[`${id}`]
      return lecture ? [lecture.course_code, lecture.section_name].filter(Boolean).join(' · ') : '—'
    },
    room: (id) => {
      const room = known.rooms[`${id}`]
      return room ? localName(room.name_ar, room.name_en, room.code || '—') : '—'
    },
    teacher: (id) => {
      const teacher = known.teachers[`${id}`]
      return teacher ? localName(teacher.name, teacher.name_en) : '—'
    },
    rule: (key) =>
      te(`pages.constraintsManagement.scoped.rules.${key}`)
        ? t(`pages.constraintsManagement.scoped.rules.${key}`)
        : key,
  }
})

/** The conflicts as the list shows them: each with its lectures, and its sentence once it is on screen. */
const items = computed(() => {
  const lectures = props.data?.names?.lectures ?? {}
  return (props.data?.conflicts ?? []).map((conflict) => {
    const ids = (conflict.lectures ?? []).map((id) => `${id}`)
    return {
      ...conflict,
      source: 'server',
      primary: ids[0] ?? '',
      lectures: ids.map((id) => ({
        id,
        course_code: lectures[id]?.course_code ?? '',
        day: lectures[id]?.day ?? '',
        start: lectures[id]?.start ?? '',
        end: lectures[id]?.end ?? '',
        is_locked: false,
      })),
      get sentence() {
        return conflictSentence(conflict, names.value)
      },
    }
  })
})
</script>

<style scoped>
.vq {
  display: grid;
  gap: 12px;
}

.vq__hint {
  margin: 0;
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}

.vq__when {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-faint);
}

.vq__again {
  justify-self: start;
}

.vq__list {
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
}

.vq__empty,
.vq__fail {
  display: grid;
  justify-items: center;
  gap: 8px;
  padding: 22px 14px;
  border: 1px dashed var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface-2);
  text-align: center;
}

.vq__empty i,
.vq__fail i {
  font-size: var(--ot-t-xl);
  color: var(--ot-text-faint);
}

.vq__empty p,
.vq__fail p {
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}

.vq__wait {
  display: grid;
  gap: 10px;
}

.vq__block {
  height: 74px;
  border-radius: var(--ot-r-md);
  background: linear-gradient(
    90deg,
    var(--ot-surface-3) 0%,
    var(--ot-surface-2) 50%,
    var(--ot-surface-3) 100%
  );
  background-size: 200% 100%;
  animation: ot-shimmer 1.2s var(--ot-ease) infinite;
  animation-delay: calc(var(--i) * 90ms);
}

.vq__block:first-child {
  height: 180px;
}

@media (prefers-reduced-motion: reduce) {
  .vq__block {
    animation: none;
  }
}
</style>
