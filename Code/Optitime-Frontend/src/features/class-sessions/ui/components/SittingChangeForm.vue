<template>
  <form
    class="cf"
    :aria-label="t(`${KEY}.sitting.forms.${form.kind}.title`)"
    @submit.prevent="$emit('submit')"
  >
    <header class="cf__head">
      <span class="cf__icon" :class="`is-${form.kind}`" aria-hidden="true">
        <i :class="ICONS[form.kind]"></i>
      </span>
      <div class="cf__titles">
        <h3>{{ t(`${KEY}.sitting.forms.${form.kind}.title`) }}</h3>
        <p>{{ t(`${KEY}.sitting.forms.${form.kind}.hint`) }}</p>
      </div>
    </header>

    <!-- Calling off may bring its make-up at once. -->
    <label v-if="form.kind === 'cancel'" class="cf__toggle">
      <input
        :checked="form.withMakeup"
        type="checkbox"
        @change="set('withMakeup', $event.target.checked)"
      />
      <span>{{ t(`${KEY}.sitting.forms.cancel.withMakeup`) }}</span>
    </label>

    <!-- When: a date of the term's teaching weeks, a start the day allows. -->
    <div v-if="needsTime" class="cf__when">
      <label class="cf__field">
        <span class="cf__label">
          <i class="bi bi-calendar-event" aria-hidden="true"></i>
          {{ t(`${KEY}.sitting.fields.date`) }}
        </span>
        <input
          :value="form.date"
          class="cf__input"
          type="date"
          :min="minDate"
          :max="term?.classes_end || undefined"
          required
          @input="set('date', $event.target.value)"
        />
        <small class="cf__hint">{{ form.date ? sayDate(form.date) : '' }}</small>
      </label>
      <label class="cf__field">
        <span class="cf__label">
          <i class="bi bi-clock" aria-hidden="true"></i>
          {{ t(`${KEY}.sitting.fields.start`) }}
        </span>
        <select
          :value="form.start"
          class="cf__input"
          dir="ltr"
          :disabled="!startOptions.length"
          @change="set('start', $event.target.value)"
        >
          <option v-if="!startOptions.length" value="">—</option>
          <option v-for="option in startOptions" :key="option" :value="option">{{ option }}</option>
        </select>
        <small class="cf__hint">
          {{
            form.date && !startOptions.length
              ? t(`${KEY}.sitting.fields.noStarts`)
              : end
                ? t(`${KEY}.sitting.fields.ends`, { time: end })
                : ''
          }}
        </small>
      </label>
    </div>

    <!-- Where: its own room, or one of the rooms free then. -->
    <fieldset v-if="form.kind !== 'restore'" class="cf__rooms">
      <legend class="cf__label">
        <i class="bi bi-door-open" aria-hidden="true"></i>
        {{ t(`${KEY}.sitting.fields.room`) }}
      </legend>
      <div class="cf__room-list" role="radiogroup" :aria-busy="check.loading ? 'true' : 'false'">
        <button
          v-if="form.kind !== 'room' && sitting?.room"
          type="button"
          role="radio"
          class="cf__room"
          :class="{ 'is-on': !form.roomId }"
          :aria-checked="!form.roomId ? 'true' : 'false'"
          @click="set('roomId', '')"
        >
          <i class="bi bi-geo-alt" aria-hidden="true"></i>
          <span>{{
            t(`${KEY}.sitting.fields.ownRoom`, { room: roomName(sitting.room, locale) })
          }}</span>
        </button>
        <button
          v-for="room in offeredRooms"
          :key="room.id"
          type="button"
          role="radio"
          class="cf__room"
          :class="{ 'is-on': form.roomId === room.id }"
          :aria-checked="form.roomId === room.id ? 'true' : 'false'"
          @click="set('roomId', room.id)"
        >
          <i :class="room.lab ? 'bi bi-pc-display' : 'bi bi-door-closed'" aria-hidden="true"></i>
          <span class="cf__room-name">{{ roomName(room, locale) }}</span>
          <small>
            {{ t(`${KEY}.sitting.fields.seats`, { count: room.capacity }) }}
            <template v-if="room.same_building">
              · {{ t(`${KEY}.sitting.fields.sameBuilding`) }}</template
            >
          </small>
        </button>
        <p v-if="check.done && !offeredRooms.length" class="cf__none">
          {{ t(`${KEY}.sitting.fields.noRooms`) }}
        </p>
        <p v-else-if="!check.done && !check.loading && needsTime" class="cf__none">
          {{ t(`${KEY}.sitting.fields.pickTime`) }}
        </p>
      </div>
    </fieldset>

    <!-- What the check found, before anything is sent. -->
    <div v-if="check.loading" class="cf__checking" aria-live="polite">
      <i class="bi bi-arrow-repeat" aria-hidden="true"></i>
      {{ t(`${KEY}.sitting.checking`) }}
    </div>
    <ul v-else-if="shownProblems.length" class="cf__problems" role="alert">
      <li v-for="(problem, index) in shownProblems" :key="index">
        <i class="bi bi-exclamation-octagon" aria-hidden="true"></i>
        <span>{{ problemText(problem, t, locale) }}</span>
      </li>
    </ul>
    <p v-else-if="check.done && placeNamed" class="cf__fine">
      <i class="bi bi-check2-circle" aria-hidden="true"></i>
      {{ t(`${KEY}.sitting.placeFree`) }}
    </p>
    <ul v-if="check.warnings.length && !check.loading" class="cf__warnings">
      <li v-for="(warning, index) in check.warnings" :key="index">
        <i class="bi bi-people" aria-hidden="true"></i>
        <span>{{ problemText(warning, t, locale) }}</span>
      </li>
    </ul>

    <label class="cf__field">
      <span class="cf__label">
        <i class="bi bi-chat-left-text" aria-hidden="true"></i>
        {{ t(`${KEY}.sitting.fields.${form.kind === 'restore' ? 'reasonOptional' : 'reason'}`) }}
      </span>
      <textarea
        :value="form.reason"
        class="cf__input cf__note"
        rows="2"
        maxlength="500"
        :placeholder="t(`${KEY}.sitting.forms.${form.kind}.placeholder`)"
        :required="form.kind !== 'restore'"
        @input="set('reason', $event.target.value)"
      ></textarea>
      <small class="cf__hint">{{ t(`${KEY}.sitting.toldHint`) }}</small>
    </label>

    <p v-if="form.error" class="cf__error" role="alert">
      <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
      {{ form.error }}
    </p>

    <div class="cf__actions">
      <AppButton type="button" :disabled="form.busy" @click="$emit('cancel')">
        {{ t(`${KEY}.sitting.back`) }}
      </AppButton>
      <AppButton
        variant="primary"
        type="submit"
        :disabled="!canSend"
        :icon="ICONS[form.kind]"
        :loading="form.busy"
      >
        {{ t(`${KEY}.sitting.forms.${form.kind}.send`) }}
      </AppButton>
    </div>
  </form>
</template>

<script setup>
/**
 * A change to one lecture on its date being made (Phase 6, step 9, part 2):
 * call it off (with a make-up), arrange its make-up, move it to another date
 * and time, put it in another room, or give it back. The place is checked as
 * it is filled in — what stands in its way, the students who have another
 * lecture then, the rooms free for it — and the reason is said before it is
 * sent, since the teacher and the students are told.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import { KEY, problemText, roomName } from '@/features/class-sessions/lib/sittings'
import { sayDate } from '@/lib/formats'

const ICONS = {
  cancel: 'bi bi-x-octagon',
  makeup: 'bi bi-arrow-repeat',
  reschedule: 'bi bi-calendar-event',
  room: 'bi bi-signpost-split',
  restore: 'bi bi-arrow-counterclockwise',
}

const props = defineProps({
  /** The form's fields (useSittingPanel's `form`). */
  form: { type: Object, required: true },
  /** What the place check found (useSittingPanel's `check`). */
  check: { type: Object, required: true },
  sitting: { type: Object, default: null },
  /** { classes_start, classes_end }: the dates a sitting may move to. */
  term: { type: Object, default: null },
  startOptions: { type: Array, default: () => [] },
  end: { type: String, default: '' },
  canSend: { type: Boolean, default: false },
  today: { type: String, default: '' },
})

const emit = defineEmits(['submit', 'cancel', 'set'])

/** A field changed: the panel's state holds the form. */
function set(field, value) {
  emit('set', field, value)
}

const { t, locale } = useI18n()

const needsTime = computed(
  () =>
    props.form.kind === 'reschedule' ||
    props.form.kind === 'makeup' ||
    (props.form.kind === 'cancel' && props.form.withMakeup),
)

/** A place is named: a whole date and time, or a room. */
const placeNamed = computed(() =>
  needsTime.value ? Boolean(props.form.date && props.form.start) : Boolean(props.form.roomId),
)

const minDate = computed(() => {
  const opens = props.term?.classes_start || ''
  return opens > props.today ? opens : props.today
})

/** The rooms offered: those free then, but the one it is held in (offered as its own). */
const offeredRooms = computed(() => {
  const own = props.sitting?.room?.id
  return (props.check.rooms ?? []).filter((room) => room.id !== own)
})

/** The problems the server refused with, else those the check found. */
const shownProblems = computed(() =>
  props.form.problems?.length ? props.form.problems : (props.check.problems ?? []),
)
</script>

<style scoped>
.cf {
  display: grid;
  gap: 14px;
  padding: 14px;
  border: 1px solid color-mix(in srgb, var(--ot-brand-400) 35%, var(--ot-border-soft));
  border-radius: var(--ot-r-lg);
  background: color-mix(in srgb, var(--ot-brand-50, #f5f3ff) 55%, var(--ot-surface));
  animation: ot-settle var(--ot-d-base, 220ms) var(--ot-ease-out, ease-out);
}

.cf__head {
  display: flex;
  align-items: flex-start;
  gap: 12px;
}

.cf__icon {
  display: grid;
  flex: none;
  place-items: center;
  width: 38px;
  height: 38px;
  border-radius: 12px;
  background: var(--ot-surface);
  color: var(--ot-brand-600);
  font-size: var(--ot-t-md);
  box-shadow: var(--ot-shadow-xs);
}

.cf__icon.is-cancel {
  color: #be123c;
}

.cf__icon.is-makeup {
  color: #6d28d9;
}

.cf__icon.is-room,
.cf__icon.is-reschedule {
  color: #0e7490;
}

.cf__icon.is-restore {
  color: #067647;
}

.cf__titles {
  display: grid;
  gap: 2px;
  min-width: 0;
}

.cf__titles h3 {
  margin: 0;
  font-size: var(--ot-t-base);
  font-weight: 700;
}

.cf__titles p {
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  line-height: var(--ot-lh-snug);
  color: var(--ot-text-muted);
}

.cf__toggle {
  display: flex;
  align-items: center;
  gap: 10px;
  min-height: 44px;
  padding: 0 12px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  font-size: var(--ot-t-sm);
  font-weight: 600;
  cursor: pointer;
}

.cf__toggle input {
  width: 18px;
  height: 18px;
  accent-color: var(--ot-brand-600);
}

.cf__when {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 10px;
}

.cf__field {
  display: grid;
  gap: 6px;
  min-width: 0;
}

.cf__label {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-soft, var(--ot-text-muted));
}

.cf__input {
  width: 100%;
  min-height: 42px;
  padding: 8px 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
}

.cf__input:focus-visible {
  outline: none;
  border-color: var(--ot-brand-500);
  box-shadow: var(--ot-ring);
}

.cf__note {
  min-height: 64px;
  resize: vertical;
  line-height: var(--ot-lh-base);
}

.cf__hint {
  min-height: 1em;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.cf__rooms {
  display: grid;
  gap: 8px;
  min-width: 0;
  margin: 0;
  padding: 0;
  border: 0;
}

.cf__room-list {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 8px;
}

.cf__room {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr);
  align-items: center;
  column-gap: 8px;
  min-height: 48px;
  padding: 8px 10px;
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
    box-shadow var(--ot-d-fast) var(--ot-ease);
}

.cf__room i {
  grid-row: span 2;
  color: var(--ot-brand-500);
}

.cf__room small {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.cf__room-name {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.cf__room:hover {
  border-color: var(--ot-brand-300);
}

.cf__room.is-on {
  border-color: var(--ot-brand-500);
  background: color-mix(in srgb, var(--ot-brand-100) 60%, var(--ot-surface));
  box-shadow: var(--ot-ring);
}

.cf__room:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.cf__none {
  grid-column: 1 / -1;
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.cf__checking,
.cf__fine {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
}

.cf__checking {
  color: var(--ot-text-muted);
}

.cf__checking i {
  animation: ot-spin 1s linear infinite;
}

.cf__fine {
  color: #067647;
}

.cf__problems,
.cf__warnings {
  display: grid;
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.cf__problems li,
.cf__warnings li {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  padding: 8px 10px;
  border-radius: var(--ot-r-md);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  line-height: var(--ot-lh-snug);
}

.cf__problems li {
  background: #fff1f2;
  color: #9f1239;
}

.cf__warnings li {
  background: #fffbeb;
  color: #92400e;
}

.cf__problems i,
.cf__warnings i {
  margin-top: 2px;
}

.cf__error {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #be123c;
}

.cf__actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 8px;
}

@media (max-width: 520px) {
  .cf {
    padding: 12px;
  }

  .cf__when,
  .cf__room-list {
    grid-template-columns: minmax(0, 1fr);
  }

  .cf__actions > * {
    flex: 1 1 0;
  }
}

@media (prefers-reduced-motion: reduce) {
  .cf,
  .cf__checking i {
    animation: none;
  }
}
</style>
