<template>
  <div class="dtw">
    <table class="dtbl" :aria-label="t(`${KEY}.day.table.label`)">
      <thead>
        <tr>
          <th class="c-time" scope="col">{{ t(`${KEY}.day.table.time`) }}</th>
          <th class="c-lec" scope="col">{{ t(`${KEY}.day.table.lecture`) }}</th>
          <th class="c-who" scope="col">{{ t(`${KEY}.day.table.teacher`) }}</th>
          <th class="c-room" scope="col">{{ t(`${KEY}.day.table.room`) }}</th>
          <th class="c-no" scope="col">{{ t(`${KEY}.day.table.session`) }}</th>
          <th class="c-state" scope="col">{{ t(`${KEY}.day.table.state`) }}</th>
          <th class="c-go" scope="col">
            <span class="ot-visually-hidden">{{ t(`${KEY}.day.table.open`) }}</span>
          </th>
        </tr>
      </thead>
      <tbody v-for="group in groups" :key="group.start">
        <tr class="dtbl__group">
          <th colspan="7" scope="rowgroup">
            <span class="grp">
              <i class="bi bi-clock" aria-hidden="true"></i>
              <b dir="ltr">{{ group.start }}</b>
              <span class="grp__n">{{
                t(`${KEY}.day.table.groupCount`, {
                  count: number(slotCounts[group.start] ?? group.items.length),
                })
              }}</span>
            </span>
          </th>
        </tr>
        <tr
          v-for="(item, index) in group.items"
          :key="item.sitting.id"
          class="dtbl__row"
          :class="[
            `is-${item.state.key}`,
            { 'is-struck': item.state.key === 'cancelled' || item.state.key === 'away' },
          ]"
          :style="{ '--i': index }"
          @click="$emit('open', item.sitting)"
        >
          <td class="c-time">
            <b class="time" dir="ltr">{{ item.sitting.start }}–{{ item.sitting.end }}</b>
          </td>
          <td class="c-lec">
            <span class="lec">
              <bdi class="lec__code">{{ item.sitting.course?.code || '—' }}</bdi>
              <span class="lec__name" :title="localName(item.sitting.course)">{{
                localName(item.sitting.course)
              }}</span>
            </span>
            <span class="lec__meta">
              <span v-if="item.sitting.section?.name"
                ><i class="bi bi-people" aria-hidden="true"></i
                >{{ item.sitting.section.name }}</span
              >
              <span
                v-if="item.sitting.topic"
                class="lec__topic"
                :title="localText(item.sitting.topic, 'title')"
                ><i class="bi bi-journal-text" aria-hidden="true"></i
                >{{ localText(item.sitting.topic, 'title') }}</span
              >
            </span>
          </td>
          <td class="c-who">
            <span class="who">
              <span class="who__name">{{ localName(item.sitting.teacher) || '—' }}</span>
              <small v-if="item.sitting.planned_teacher" class="who__was">{{
                t(`${KEY}.day.table.insteadOf`, {
                  name: localName(item.sitting.planned_teacher),
                })
              }}</small>
            </span>
          </td>
          <td class="c-room">
            <span class="room">
              <bdi class="room__code">{{ item.sitting.room?.code || '—' }}</bdi>
              <small class="room__name">{{ roomLabel(item.sitting.room) }}</small>
              <small v-if="item.sitting.planned_room" class="room__was">{{
                t(`${KEY}.day.table.insteadOf`, { name: item.sitting.planned_room.code || '' })
              }}</small>
            </span>
          </td>
          <td class="c-no">
            <span v-if="item.sitting.sitting_no" class="no">
              <b dir="ltr">{{ number(item.sitting.sitting_no) }}/{{ number(item.sitting.of) }}</b>
              <span class="no__track" aria-hidden="true"
                ><span
                  class="no__bar"
                  :style="{
                    inlineSize: `${Math.min(100, (item.sitting.sitting_no / Math.max(1, item.sitting.of)) * 100)}%`,
                  }"
                ></span
              ></span>
            </span>
            <small v-else class="no is-none">{{ t(`${KEY}.day.unnumbered`) }}</small>
          </td>
          <td class="c-state">
            <span class="state" :class="`is-${item.state.key}`">
              <i :class="item.state.icon" aria-hidden="true"></i>{{ item.state.label }}
            </span>
            <small v-if="item.note" class="state__why" :title="item.note">{{ item.note }}</small>
          </td>
          <td class="c-go">
            <button
              type="button"
              class="go"
              :aria-label="
                t(`${KEY}.day.table.openOne`, { course: item.sitting.course?.code || '' })
              "
              @click.stop="$emit('open', item.sitting)"
            >
              <i :class="rtl ? 'bi bi-chevron-left' : 'bi bi-chevron-right'" aria-hidden="true"></i>
            </button>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>

<script setup>
/**
 * A date's lectures as a table, under the time they start (Phase 6, step 9):
 * when, what (course, section, the syllabus' topic), who teaches it (and for
 * whom, when a substitute does), where (and instead of which room), which of
 * its section's sessions it is, and its state: called off, moved, a make-up,
 * a substitute's, or simply past, under way or to come, with the reason
 * beneath. A row opens the lecture in the side panel.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { changeNote, KEY } from '@/features/class-sessions/lib/sittings'
import { number } from '@/lib/formats'
import { localName, localText } from '@/lib/names'
import { toMinutes } from '@/lib/clock'

const props = defineProps({
  /** This page's lectures, by start and then the changed first. */
  sittings: { type: Array, default: () => [] },
  date: { type: String, default: '' },
  today: { type: String, default: '' },
  /** Minutes since midnight now, to tell what is under way today. */
  nowMinutes: { type: Number, default: 0 },
  /** How many lectures start at each time under the filters (a time can run over pages). */
  slotCounts: { type: Object, default: () => ({}) },
})

defineEmits(['open'])
const { t, locale } = useI18n()
const rtl = computed(() => locale.value === 'ar')

const STATES = {
  cancelled: 'bi bi-x-octagon',
  away: 'bi bi-calendar-x',
  makeup: 'bi bi-arrow-repeat',
  movedIn: 'bi bi-calendar-plus',
  needs: 'bi bi-person-exclamation',
  covered: 'bi bi-person-check',
  proposed: 'bi bi-person-plus',
  room: 'bi bi-signpost-split',
  now: 'bi bi-broadcast',
  past: 'bi bi-check2',
  upcoming: 'bi bi-hourglass-top',
}

/** A lecture's state, the change first: called off, moved away or in, a make-up, a substitute's, another room; else when it falls. */
function stateOf(sitting) {
  let key
  if (sitting.status === 'cancelled') key = 'cancelled'
  else if (sitting.status === 'rescheduled') key = 'away'
  else if (sitting.kind === 'makeup') key = 'makeup'
  else if (sitting.kind === 'moved') key = 'movedIn'
  else if (sitting.substitution?.state === 'needed') key = 'needs'
  else if (sitting.planned_teacher) key = 'covered'
  else if (sitting.substitution?.state === 'proposed') key = 'proposed'
  else if (sitting.planned_room) key = 'room'
  else if (props.date < props.today) key = 'past'
  else if (props.date > props.today) key = 'upcoming'
  else if (props.nowMinutes >= toMinutes(sitting.end)) key = 'past'
  else if (props.nowMinutes >= toMinutes(sitting.start)) key = 'now'
  else key = 'upcoming'
  return { key, icon: STATES[key], label: t(`${KEY}.day.states.${key}`) }
}

const groups = computed(() => {
  const out = []
  for (const sitting of props.sittings) {
    const state = stateOf(sitting)
    const note = changeNote(sitting, t, locale.value)?.text ?? ''
    const item = { sitting, state, note }
    const last = out[out.length - 1]
    if (last && last.start === sitting.start) last.items.push(item)
    else out.push({ start: sitting.start, items: [item] })
  }
  return out
})

function roomLabel(room) {
  const name = localName(room)
  return name && name !== room?.code ? name : ''
}
</script>

<style scoped src="@/features/class-sessions/ui/styles/day-table.css"></style>
