<template>
  <div class="sd">
    <div v-if="loading && !data" class="sd__wait" aria-busy="true">
      <span v-for="n in 4" :key="n" class="sd__block" :style="{ '--i': n }"></span>
    </div>

    <p v-else-if="error && !data" class="sd__error" role="alert">
      <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
      {{ error }}
    </p>

    <template v-else-if="sitting">
      <!-- Where and when it is held, and what changed it. -->
      <section class="sd__card" :class="{ 'is-off': notHeld }">
        <p class="sd__when">
          <strong>{{ sayDate(sitting.date) }}</strong>
          <span dir="ltr">{{ sitting.start }}–{{ sitting.end }}</span>
        </p>
        <dl class="sd__facts">
          <div>
            <dt>
              <i class="bi bi-door-open" aria-hidden="true"></i>{{ t(`${KEY}.sitting.room`) }}
            </dt>
            <dd>
              {{ roomName(sitting.room, locale) || '—' }}
              <s v-if="sitting.planned_room" class="sd__was">{{
                roomName(sitting.planned_room, locale)
              }}</s>
            </dd>
          </div>
          <div v-if="sitting.teacher">
            <dt>
              <i class="bi bi-person-video3" aria-hidden="true"></i
              >{{ t(`${KEY}.sitting.teacher`) }}
            </dt>
            <dd>{{ localName(sitting.teacher) }}</dd>
          </div>
          <div>
            <dt><i class="bi bi-hash" aria-hidden="true"></i>{{ t(`${KEY}.sitting.number`) }}</dt>
            <dd>
              <template v-if="sitting.sitting_no">{{
                t(`${KEY}.day.numbered`, { no: number(sitting.sitting_no), of: number(sitting.of) })
              }}</template>
              <template v-else>{{ t(`${KEY}.day.unnumbered`) }}</template>
            </dd>
          </div>
          <div>
            <dt>
              <i class="bi bi-calendar-range" aria-hidden="true"></i>{{ t(`${KEY}.sitting.week`) }}
            </dt>
            <dd>{{ number(sitting.week_no) }}</dd>
          </div>
        </dl>
        <p v-if="note" class="sd__note" :class="`is-${note.tone}`">
          <i :class="note.icon" aria-hidden="true"></i>
          {{ note.text }}
        </p>
        <p v-if="sitting.topic" class="sd__topic">
          <i class="bi bi-journal-text" aria-hidden="true"></i>
          {{ localText(sitting.topic, 'title') }}
        </p>

        <!-- The sittings it is linked to: where it went, where it came from, its make-ups. -->
        <div v-if="links.length" class="sd__links">
          <button
            v-for="link in links"
            :key="link.id"
            type="button"
            class="sd__link"
            @click="$emit('go', link.id)"
          >
            <i :class="link.icon" aria-hidden="true"></i>
            <span>{{ link.text }}</span>
            <i class="bi bi-chevron-left sd__chev" aria-hidden="true"></i>
          </button>
        </div>
      </section>

      <!-- Who teaches it: a substitute, one proposed, or one awaited (step 9, part 3). -->
      <section
        v-if="cover || data.can_substitute"
        class="sd__cover"
        :class="cover ? `is-${cover.state}` : 'is-none'"
      >
        <template v-if="cover">
          <h3 class="sd__cover-title">
            <i class="bi bi-person-check" aria-hidden="true"></i>
            {{ t(`${KEY}.sitting.cover.title`) }}
          </h3>
          <p class="sd__cover-text">{{ cover.text }}</p>
          <p v-if="cover.leave" class="sd__cover-leave">
            <i class="bi bi-luggage" aria-hidden="true"></i>{{ cover.leave }}
          </p>
        </template>
        <RouterLink
          v-if="data.can_substitute"
          class="sd__cover-link"
          :to="{ name: 'substitutes', query: { session: sitting.id } }"
        >
          <i class="bi bi-people" aria-hidden="true"></i>
          {{ t(`${KEY}.sitting.cover.${cover ? 'manage' : 'find'}`) }}
        </RouterLink>
      </section>

      <!-- What may be done with it now. -->
      <section v-if="manages" class="sd__do" :aria-label="t(`${KEY}.sitting.actionsLabel`)">
        <p v-if="can.locked" class="sd__locked">
          <i :class="LOCK_ICONS[can.locked] || 'bi bi-lock'" aria-hidden="true"></i>
          {{ t(`${KEY}.sitting.locked.${can.locked}`) }}
        </p>
        <template v-else>
          <p v-if="can.decided_by" class="sd__decided">
            <i class="bi bi-info-circle" aria-hidden="true"></i>
            {{ t(`${KEY}.sitting.decidedBy.${decidedBy}`) }}
          </p>
          <SittingChangeForm
            v-if="form.kind"
            :can-send="canSend"
            :check="check"
            :end="end"
            :form="form"
            :sitting="sitting"
            :start-options="startOptions"
            :term="data.term"
            :today="today"
            @cancel="$emit('cancel-form')"
            @set="(field, value) => $emit('set', field, value)"
            @submit="$emit('submit')"
          />
          <div v-else-if="actions.length" class="sd__actions">
            <button
              v-for="action in actions"
              :key="action"
              type="button"
              class="sd__action"
              :class="`is-${action}`"
              @click="$emit('start', action)"
            >
              <i :class="ACTION_ICONS[action]" aria-hidden="true"></i>
              <span>{{ t(`${KEY}.sitting.actions.${action}`) }}</span>
            </button>
          </div>
          <p v-else class="sd__locked">
            <i class="bi bi-slash-circle" aria-hidden="true"></i>
            {{ t(`${KEY}.sitting.nothingToDo`) }}
          </p>
          <!-- The best places for it, the rest of the timetable kept (step 9, part 4). -->
          <SittingAlternatives
            v-if="!form.kind && alternatives && (can.room || can.reschedule)"
            :state="alternatives"
            @pick="(place) => $emit('pick-alternative', place)"
            @suggest="$emit('suggest')"
          />
        </template>
      </section>

      <!-- What happened to it, in order. -->
      <section class="sd__history" :aria-label="t(`${KEY}.history.title`)">
        <h3>{{ t(`${KEY}.history.title`) }}</h3>
        <p v-if="!history.length" class="sd__empty">{{ t(`${KEY}.history.none`) }}</p>
        <ol v-else class="sd__steps">
          <li
            v-for="item in history"
            :key="item.id"
            class="sd__step"
            :class="[`is-${item.tone}`, { 'is-void': item.voided }]"
          >
            <span class="sd__dot" aria-hidden="true"><i :class="item.icon"></i></span>
            <div class="sd__step-body">
              <p class="sd__step-title">
                {{ item.title }}
                <span v-if="item.voided" class="sd__void">{{ t(`${KEY}.history.voided`) }}</span>
              </p>
              <p v-if="item.reason" class="sd__reason">«{{ item.reason }}»</p>
              <p class="sd__meta">
                <span>{{ item.by }}</span>
                <span v-if="item.at">{{ item.at }}</span>
                <span v-if="item.told" class="sd__told"
                  ><i class="bi bi-bell" aria-hidden="true"></i>{{ t(`${KEY}.history.told`) }}</span
                >
              </p>
            </div>
          </li>
        </ol>
      </section>
    </template>
  </div>
</template>

<script setup>
/**
 * One lecture on its date (Phase 6, step 9, part 2): where and when it is
 * held, its number among its section's sittings and the week's topic, what
 * changed it and the sittings it is linked to; for the coordinator, what may
 * be done with it now, or why nothing may; and its history, each change with
 * its reason, who made it and whether the people concerned were told.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  changeNote,
  historyItem,
  KEY,
  roomName,
  whenText,
} from '@/features/class-sessions/lib/sittings'
import SittingAlternatives from '@/features/class-sessions/ui/components/SittingAlternatives.vue'
import SittingChangeForm from '@/features/class-sessions/ui/components/SittingChangeForm.vue'
import { number, sayDate, shortDateTime } from '@/lib/formats'
import { localName, localText } from '@/lib/names'

const ACTION_ICONS = {
  cancel: 'bi bi-x-octagon',
  makeup: 'bi bi-arrow-repeat',
  reschedule: 'bi bi-calendar-event',
  room: 'bi bi-signpost-split',
  restore: 'bi bi-arrow-counterclockwise',
}

const LOCK_ICONS = {
  past: 'bi bi-clock-history',
  being_laid: 'bi bi-arrow-repeat',
  term_closed: 'bi bi-lock',
}

const props = defineProps({
  /** useSittingPanel's `panel.data`: { sitting, history, can, term, starts }. */
  data: { type: Object, default: null },
  loading: { type: Boolean, default: false },
  error: { type: String, default: '' },
  manages: { type: Boolean, default: false },
  form: { type: Object, required: true },
  check: { type: Object, required: true },
  startOptions: { type: Array, default: () => [] },
  end: { type: String, default: '' },
  canSend: { type: Boolean, default: false },
  today: { type: String, default: '' },
  /** The best places for it (step 9, part 4): `{ loading, loaded, error, items, tookMs }`. */
  alternatives: { type: Object, default: null },
})

defineEmits(['start', 'cancel-form', 'submit', 'go', 'set', 'suggest', 'pick-alternative'])

const { t, locale } = useI18n()

const sitting = computed(() => props.data?.sitting ?? null)

/** Someone standing in for its teacher, proposed, or awaited; and the leave behind it. */
const cover = computed(() => {
  const sub = props.data?.substitution
  if (!sub) return null
  const name = localName(sub.substitute)
  return {
    state: sub.state,
    text:
      sub.state === 'confirmed'
        ? t(`${KEY}.sitting.cover.confirmed`, { name })
        : sub.state === 'proposed'
          ? t(`${KEY}.sitting.cover.proposed`, { name })
          : t(`${KEY}.sitting.cover.needed`),
    leave: sub.leave
      ? t(`${KEY}.sitting.cover.leave`, {
          from: sayDate(sub.leave.starts_on),
          to: sayDate(sub.leave.ends_on),
        })
      : sub.apology
        ? t(`${KEY}.sitting.cover.apology`)
        : '',
  }
})
const can = computed(() => props.data?.can ?? {})
const notHeld = computed(() => ['cancelled', 'rescheduled'].includes(sitting.value?.status))
const note = computed(() => (sitting.value ? changeNote(sitting.value, t, locale.value) : null))
const decidedBy = computed(() =>
  ['apology', 'room_problem', 'resource_request', 'makeup'].includes(can.value.decided_by)
    ? can.value.decided_by
    : 'other',
)

/** What may be done, in the order a coordinator weighs it. */
const actions = computed(() =>
  ['reschedule', 'room', 'cancel', 'makeup', 'restore'].filter((action) => can.value[action]),
)

const links = computed(() => {
  const current = sitting.value
  if (!current) return []
  const out = []
  if (current.moved_to) {
    out.push({
      id: current.moved_to.id,
      icon: 'bi bi-box-arrow-up-right',
      text: t(`${KEY}.sitting.links.movedTo`, { when: whenText(current.moved_to, locale.value) }),
    })
  }
  for (const makeup of current.makeups ?? []) {
    out.push({
      id: makeup.id,
      icon: 'bi bi-arrow-repeat',
      text: t(`${KEY}.sitting.links.makeup`, { when: whenText(makeup, locale.value) }),
    })
  }
  if (current.original) {
    out.push({
      id: current.original.id,
      icon: 'bi bi-box-arrow-in-down-left',
      text: t(`${KEY}.sitting.links.${current.kind === 'makeup' ? 'makesUp' : 'movedFrom'}`, {
        when: whenText(current.original, locale.value),
      }),
    })
  }
  return out
})

/** The history, newest last; a sitting moved here says so once (the move on its original says where). */
const history = computed(() =>
  (props.data?.history ?? [])
    .filter(
      (change) =>
        !(
          change.type === 'makeup_created' &&
          change.of === 'stand_in' &&
          change.sitting?.kind === 'moved'
        ),
    )
    .map((change) => ({
      id: change.id,
      ...historyItem(change, t, locale.value),
      reason: change.reason || '',
      at: change.decided_at ? shortDateTime(change.decided_at) : '',
      told: Boolean(change.notified_at),
      voided: Boolean(change.voided_at),
    })),
)
</script>

<style scoped>
.sd {
  display: grid;
  gap: 14px;
}

.sd__wait {
  display: grid;
  gap: 10px;
}

.sd__block {
  height: 72px;
  border-radius: var(--ot-r-md);
  background: linear-gradient(
    90deg,
    var(--ot-surface-3) 0%,
    var(--ot-surface-2) 50%,
    var(--ot-surface-3) 100%
  );
  background-size: 200% 100%;
  animation: ot-shimmer 1.2s var(--ot-ease) infinite;
  animation-delay: calc(var(--i) * 80ms);
}

.sd__error {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  padding: 12px 14px;
  border-radius: var(--ot-r-md);
  background: #fff1f2;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: #be123c;
}

.sd__card {
  display: grid;
  gap: 10px;
  padding: 14px;
  border: 1px solid var(--ot-border-soft);
  border-inline-start: 4px solid var(--ot-brand-400);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
}

.sd__card.is-off {
  border-inline-start-color: #e11d48;
  background: var(--ot-surface-2);
}

.sd__card p {
  margin: 0;
}

.sd__when {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 4px 12px;
  font-size: var(--ot-t-base);
}

.sd__when strong {
  font-weight: 700;
}

.sd__when span {
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text-muted);
  font-variant-numeric: tabular-nums;
}

.sd__facts {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 8px 14px;
  margin: 0;
}

.sd__facts div {
  display: grid;
  gap: 2px;
  min-width: 0;
}

.sd__facts dt {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.sd__facts dd {
  margin: 0;
  overflow-wrap: anywhere;
  font-size: var(--ot-t-sm);
  font-weight: 600;
}

.sd__was {
  margin-inline-start: 6px;
  font-weight: 600;
  color: var(--ot-text-muted);
}

.sd__note {
  display: inline-flex;
  align-items: center;
  justify-self: start;
  gap: 6px;
  max-width: 100%;
  padding: 3px 10px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  line-height: var(--ot-lh-snug);
}

.sd__note.is-bad {
  background: #fff1f2;
  color: #be123c;
}

.sd__note.is-makeup {
  background: #f5f3ff;
  color: #6d28d9;
}

.sd__note.is-moved {
  background: #ecfeff;
  color: #0e7490;
}

.sd__note.is-covered {
  background: #ecfdf5;
  color: #047857;
}

.sd__note.is-needs {
  background: #fffbeb;
  color: #b45309;
}

.sd__note.is-info {
  background: #eff6ff;
  color: #1d4ed8;
}

/* ---- Who teaches it (step 9, part 3) ---- */

.sd__cover {
  display: grid;
  gap: 8px;
  padding: 14px 16px;
  border: 1px solid color-mix(in srgb, var(--tone, #0d9488) 30%, transparent);
  border-radius: var(--ot-r-lg);
  background: color-mix(in srgb, var(--tone, #0d9488) 7%, var(--ot-surface));
}

.sd__cover.is-confirmed {
  --tone: #059669;
}

.sd__cover.is-proposed {
  --tone: #2563eb;
}

.sd__cover.is-needed {
  --tone: #d97706;
}

.sd__cover.is-none {
  --tone: #6d5efc;
  border-style: dashed;
}

.sd__cover-title {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: color-mix(in srgb, var(--tone) 80%, #0f172a);
}

.sd__cover-text,
.sd__cover-leave {
  margin: 0;
  font-size: var(--ot-t-sm);
  line-height: var(--ot-lh-base);
  color: var(--ot-text);
}

.sd__cover-leave {
  display: flex;
  align-items: center;
  gap: 6px;
  color: var(--ot-text-muted);
}

.sd__cover-link {
  display: inline-flex;
  align-items: center;
  justify-self: start;
  gap: 7px;
  min-height: 36px;
  padding: 0 14px;
  border-radius: var(--ot-r-pill);
  background: var(--tone);
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: #fff;
  text-decoration: none;
  transition:
    transform var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-fast) var(--ot-ease);
}

.sd__cover-link:hover {
  transform: translateY(-1px);
  box-shadow: 0 8px 18px -10px var(--tone);
}

.sd__cover-link:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.sd__topic {
  display: inline-flex;
  align-items: baseline;
  gap: 6px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  line-height: var(--ot-lh-snug);
  color: var(--ot-text-soft, var(--ot-text-muted));
}

.sd__links {
  display: grid;
  gap: 6px;
}

.sd__link {
  display: flex;
  align-items: center;
  gap: 8px;
  min-height: 40px;
  padding: 6px 10px;
  border: 1px dashed var(--ot-border);
  border-radius: var(--ot-r-md);
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
  text-align: start;
  cursor: pointer;
}

.sd__link:hover {
  border-color: var(--ot-brand-400);
  background: var(--ot-surface-2);
}

.sd__link:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.sd__link span {
  flex: 1;
  min-width: 0;
}

.sd__chev {
  color: var(--ot-text-faint);
}

html[dir='ltr'] .sd__chev {
  transform: scaleX(-1);
}

.sd__do {
  display: grid;
  gap: 10px;
}

.sd__locked,
.sd__decided {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  margin: 0;
  padding: 10px 12px;
  border-radius: var(--ot-r-md);
  background: var(--ot-surface-2);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  line-height: var(--ot-lh-snug);
  color: var(--ot-text-muted);
}

.sd__decided {
  background: #eff6ff;
  color: #1e40af;
}

.sd__actions {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
  gap: 8px;
}

.sd__action {
  display: flex;
  align-items: center;
  gap: 8px;
  min-height: 46px;
  padding: 8px 12px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
  text-align: start;
  cursor: pointer;
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease);
}

.sd__action i {
  font-size: var(--ot-t-base);
  color: var(--ot-brand-600);
}

.sd__action.is-cancel i {
  color: #be123c;
}

.sd__action.is-makeup i {
  color: #6d28d9;
}

.sd__action.is-room i,
.sd__action.is-reschedule i {
  color: #0e7490;
}

.sd__action.is-restore i {
  color: #067647;
}

.sd__action:hover {
  border-color: var(--ot-brand-300);
  box-shadow: var(--ot-shadow-sm);
  transform: translateY(-1px);
}

.sd__action:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.sd__history {
  display: grid;
  gap: 10px;
}

.sd__history h3 {
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 700;
}

.sd__empty {
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.sd__steps {
  display: grid;
  gap: 0;
  margin: 0;
  padding: 0;
  list-style: none;
}

.sd__step {
  position: relative;
  display: flex;
  gap: 12px;
  padding-bottom: 14px;
}

.sd__step:not(:last-child)::before {
  content: '';
  position: absolute;
  inset-block: 30px 0;
  inset-inline-start: 13px;
  width: 2px;
  background: var(--ot-border-soft);
}

.sd__dot {
  display: grid;
  flex: none;
  place-items: center;
  width: 28px;
  height: 28px;
  border-radius: 50%;
  background: #ecfeff;
  color: #0e7490;
  font-size: var(--ot-t-sm);
}

.sd__step.is-bad .sd__dot {
  background: #fff1f2;
  color: #be123c;
}

.sd__step.is-good .sd__dot {
  background: #ecfdf3;
  color: #067647;
}

.sd__step-body {
  display: grid;
  gap: 3px;
  min-width: 0;
}

.sd__step-body p {
  margin: 0;
}

.sd__step-title {
  font-size: var(--ot-t-sm);
  font-weight: 600;
  line-height: var(--ot-lh-snug);
}

.sd__step.is-void .sd__step-title {
  text-decoration: line-through;
  color: var(--ot-text-muted);
}

.sd__void {
  margin-inline-start: 6px;
  padding: 0 7px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font-size: var(--ot-t-2xs);
  text-decoration: none;
  display: inline-block;
}

.sd__reason {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  line-height: var(--ot-lh-base);
  color: var(--ot-text-soft, var(--ot-text));
}

.sd__meta {
  display: flex;
  flex-wrap: wrap;
  gap: 2px 10px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.sd__told {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  color: #067647;
}

@media (max-width: 520px) {
  .sd__facts {
    grid-template-columns: minmax(0, 1fr);
  }

  .sd__actions {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (prefers-reduced-motion: reduce) {
  .sd__block {
    animation: none;
  }

  .sd__action {
    transition: none;
  }
}
</style>
