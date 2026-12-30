<template>
  <li class="srr" :class="{ 'is-off': !rule.is_active, 'is-bad': Boolean(issue) }">
    <div class="srr__grid">
      <!-- What the rule is -->
      <label class="srr__field srr__field--wide">
        <span class="srr__label">{{ t(`${KEY}.fields.rule`) }}</span>
        <span class="srr__pick">
          <i :class="RULE_ICONS[rule.rule_key] || 'bi bi-sliders'" aria-hidden="true"></i>
          <select
            class="srr__select"
            :disabled="disabled"
            :value="rule.rule_key"
            @change="$emit('update', { rule_key: $event.target.value })"
          >
            <option v-for="key in ruleKeys" :key="key" :value="key">
              {{ t(`${KEY}.rules.${key}`) }}
            </option>
          </select>
        </span>
      </label>

      <!-- What it is about -->
      <label class="srr__field">
        <span class="srr__label">{{ t(`${KEY}.fields.scope`) }}</span>
        <span class="srr__pick">
          <i :class="SCOPE_ICONS[rule.scope_type] || 'bi bi-dot'" aria-hidden="true"></i>
          <select
            class="srr__select"
            :disabled="disabled"
            :value="rule.scope_type"
            @change="$emit('update', { scope_type: $event.target.value })"
          >
            <option v-for="scope in allowedScopes" :key="scope" :value="scope">
              {{ t(`${KEY}.scopes.${scope}`) }}
            </option>
          </select>
        </span>
      </label>

      <label v-if="rule.scope_type !== 'global'" class="srr__field srr__field--wide">
        <span class="srr__label">{{ t(`${KEY}.fields.thing`) }}</span>
        <span class="srr__pick">
          <i class="bi bi-search" aria-hidden="true"></i>
          <select
            class="srr__select"
            :disabled="disabled || !things.length"
            :value="rule.scope_id || ''"
            @change="pickThing($event.target.value)"
          >
            <option value="">{{ t(`${KEY}.fields.choose`) }}</option>
            <!-- A rule whose thing has since gone keeps it on the list, named
                 as missing, rather than silently changing what it is about. -->
            <option v-if="rule.orphaned && rule.scope_id" :value="rule.scope_id">
              {{ t(`${KEY}.missingThing`) }}
            </option>
            <GroupedOptions :groups="thingGroups" />
          </select>
        </span>
      </label>
    </div>

    <!-- What it says -->
    <div class="srr__grid srr__grid--value">
      <label v-if="hasField('hours')" class="srr__field">
        <span class="srr__label">{{ t(`${KEY}.fields.hours`) }}</span>
        <input
          class="srr__input"
          :disabled="disabled"
          max="24"
          min="0.5"
          step="0.5"
          type="number"
          :value="rule.value.hours ?? ''"
          @input="$emit('value', { hours: Number($event.target.value) })"
        />
      </label>

      <label v-if="hasField('days_count')" class="srr__field">
        <span class="srr__label">{{ t(`${KEY}.fields.daysCount`) }}</span>
        <input
          class="srr__input"
          :disabled="disabled"
          max="7"
          min="1"
          step="1"
          type="number"
          :value="rule.value.days_count ?? ''"
          @input="$emit('value', { days_count: Number($event.target.value) })"
        />
      </label>

      <template v-if="hasField('start')">
        <label class="srr__field">
          <span class="srr__label">{{ t(`${KEY}.fields.day`) }}</span>
          <span class="srr__pick">
            <i class="bi bi-calendar-event" aria-hidden="true"></i>
            <select
              class="srr__select"
              :disabled="disabled"
              :value="rule.value.day || ''"
              @change="$emit('value', { day: $event.target.value })"
            >
              <option value="">{{ t(`${KEY}.everyDay`) }}</option>
              <option v-for="day in WEEK_DAYS" :key="day" :value="day">
                {{ t(`common.days.${short(day)}`) }}
              </option>
            </select>
          </span>
        </label>
        <label class="srr__field">
          <span class="srr__label">{{ t(`${KEY}.fields.from`) }}</span>
          <input
            class="srr__input"
            :disabled="disabled"
            type="time"
            :value="rule.value.start || ''"
            @input="$emit('value', { start: $event.target.value })"
          />
        </label>
        <label class="srr__field">
          <span class="srr__label">{{ t(`${KEY}.fields.to`) }}</span>
          <input
            class="srr__input"
            :disabled="disabled"
            type="time"
            :value="rule.value.end || ''"
            @input="$emit('value', { end: $event.target.value })"
          />
        </label>
      </template>

      <div v-if="hasField('days')" class="srr__field srr__field--wide">
        <span class="srr__label">{{ t(`${KEY}.fields.days`) }}</span>
        <div class="srr__days" role="group" :aria-label="t(`${KEY}.fields.days`)">
          <button
            v-for="day in WEEK_DAYS"
            :key="day"
            type="button"
            class="srr__day"
            :class="{ 'is-on': (rule.value.days || []).includes(day) }"
            :aria-pressed="(rule.value.days || []).includes(day) ? 'true' : 'false'"
            :disabled="disabled"
            @click="toggleDay(day)"
          >
            {{ t(`common.days.${short(day)}`) }}
          </button>
        </div>
      </div>
    </div>

    <!-- How firmly, and whether it is running at all -->
    <div class="srr__foot">
      <div class="srr__kind" role="group" :aria-label="t(`${KEY}.fields.strength`)">
        <button
          type="button"
          class="srr__strength"
          :class="{ 'is-on': rule.is_hard }"
          :aria-pressed="rule.is_hard ? 'true' : 'false'"
          :disabled="disabled"
          @click="$emit('update', { is_hard: true })"
        >
          <i class="bi bi-shield-lock" aria-hidden="true"></i>
          {{ t(`${KEY}.hard`) }}
        </button>
        <button
          type="button"
          class="srr__strength"
          :class="{ 'is-on': !rule.is_hard }"
          :aria-pressed="!rule.is_hard ? 'true' : 'false'"
          :disabled="disabled"
          @click="$emit('update', { is_hard: false })"
        >
          <i class="bi bi-hand-thumbs-up" aria-hidden="true"></i>
          {{ t(`${KEY}.soft`) }}
        </button>
      </div>

      <label v-if="!rule.is_hard" class="srr__weight">
        <span class="srr__label">{{ t(`${KEY}.fields.weight`) }}</span>
        <input
          class="srr__range"
          :disabled="disabled"
          max="10"
          min="1"
          step="1"
          type="range"
          :value="rule.weight"
          @input="$emit('update', { weight: Number($event.target.value) })"
        />
        <b>{{ rule.weight }}</b>
      </label>

      <label class="srr__switch">
        <input
          type="checkbox"
          :checked="rule.is_active"
          :disabled="disabled"
          @change="$emit('update', { is_active: $event.target.checked })"
        />
        <span>{{ t(`${KEY}.active`) }}</span>
      </label>

      <button
        v-if="!disabled"
        type="button"
        class="srr__remove"
        :aria-label="t(`${KEY}.remove`)"
        :title="t(`${KEY}.remove`)"
        @click="$emit('remove')"
      >
        <i class="bi bi-trash3" aria-hidden="true"></i>
      </button>
    </div>

    <p v-if="issue" class="srr__issue">
      <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
      {{ issue }}
    </p>
    <p v-else class="srr__says">{{ sentence }}</p>
  </li>
</template>

<script setup>
/**
 * One rule that belongs to one thing, and everything it needs said about it.
 *
 * The rule reads back as a sentence under the fields, because "max_daily_hours
 * · instructor · 4" is not something anybody can check at a glance, and a rule
 * nobody can check is a rule nobody trusts.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import GroupedOptions from '@/components/common/GroupedOptions.vue'
import { useOptionGroups } from '@/lib/useOptionGroups'
import { RULE_ICONS, SCOPE_ICONS, WEEK_DAYS } from '@/features/constraints/lib/scopedRules'

const KEY = 'pages.constraintsManagement.scoped'

const props = defineProps({
  rule: { type: Object, required: true },
  /** The server's catalogue: which rules exist and what each may be about. */
  catalogue: { type: Object, default: () => ({}) },
  /** [{ id, label, heading }] of the kind of thing this rule is about. */
  things: { type: Array, default: () => [] },
  issue: { type: String, default: '' },
  disabled: { type: Boolean, default: false },
})

const emit = defineEmits(['update', 'value', 'remove'])

const { t } = useI18n()
const { groupChoices } = useOptionGroups()

/** Under what each belongs to (a department's college, a room's building…), as every list shows them. */
const thingGroups = computed(() =>
  groupChoices(props.things, {
    value: (thing) => thing.id,
    label: (thing) => thing.label,
    heading: (thing) => thing.heading,
  }),
)

const ruleKeys = computed(() => Object.keys(props.catalogue))

const allowedScopes = computed(() => props.catalogue[props.rule.rule_key]?.scopes ?? ['global'])

const fields = computed(() => props.catalogue[props.rule.rule_key]?.fields ?? [])

function hasField(name) {
  return fields.value.includes(name)
}

function short(day) {
  return day.slice(0, 3)
}

/**
 * Naming the thing here rather than waiting for the server's next answer:
 * otherwise a rule reads as being about a "deleted thing" for as long as it
 * sits unsaved, which is alarming and untrue.
 */
function pickThing(id) {
  const chosen = props.things.find((thing) => `${thing.id}` === `${id}`)
  emit('update', {
    scope_id: id || null,
    scope_name: chosen?.label ?? '',
    orphaned: Boolean(id) && !chosen,
  })
}

function toggleDay(day) {
  const days = Array.isArray(props.rule.value.days) ? [...props.rule.value.days] : []
  const at = days.indexOf(day)
  if (at >= 0) days.splice(at, 1)
  else days.push(day)
  emit('value', { days })
}

/**
 * A number and the thing it counts, in the reader's language.
 *
 * Arabic counts in three shapes — one, two, and several — so "4 ساعة" is
 * simply wrong where "4 ساعات" is right, and a sentence nobody would say is a
 * sentence nobody reads.
 */
function countPhrase(kind, value) {
  const count = Number(value) || 0
  const shape = count === 1 ? 'one' : count === 2 ? 'two' : 'many'
  return t(`${KEY}.units.${kind}.${shape}`, { count })
}

/** The rule in one line of ordinary language. */
const sentence = computed(() => {
  const about =
    props.rule.scope_type === 'global'
      ? t(`${KEY}.aboutEveryone`)
      : props.rule.scope_name || t(`${KEY}.missingThing`)
  const value = props.rule.value ?? {}

  const says = {
    max_daily_hours: () =>
      t(`${KEY}.says.maxDailyHours`, { hours: countPhrase('hours', value.hours) }),
    max_consecutive_hours: () =>
      t(`${KEY}.says.maxConsecutiveHours`, { hours: countPhrase('hours', value.hours) }),
    max_weekly_days: () =>
      t(`${KEY}.says.maxWeeklyDays`, { count: countPhrase('days', value.days_count) }),
    no_classes_window: () =>
      value.day
        ? t(`${KEY}.says.noClassesOnDay`, {
            day: t(`common.days.${short(value.day)}`),
            from: value.start,
            to: value.end,
          })
        : t(`${KEY}.says.noClassesEveryDay`, { from: value.start, to: value.end }),
    preferred_days: () =>
      t(`${KEY}.says.preferredDays`, {
        days: (value.days ?? []).map((day) => t(`common.days.${short(day)}`)).join('، '),
      }),
  }

  const body = says[props.rule.rule_key]?.() ?? ''
  const strength = props.rule.is_hard ? t(`${KEY}.asWall`) : t(`${KEY}.asWish`)

  return `${about}: ${body} — ${strength}`
})
</script>

<style scoped>
.srr {
  display: grid;
  gap: 10px;
  padding: 14px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md, 16px);
  background: var(--ot-surface);
  transition:
    border-color var(--ot-d-base) var(--ot-ease),
    opacity var(--ot-d-base) var(--ot-ease);
}

.srr.is-off {
  opacity: 0.62;
}

.srr.is-bad {
  border-color: color-mix(in srgb, var(--ot-danger, #b91c1c) 45%, var(--ot-border));
}

.srr__grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
  gap: 10px;
}

.srr__grid--value {
  padding-block-start: 2px;
}

.srr__field {
  display: grid;
  gap: 4px;
  min-inline-size: 0;
}

.srr__field--wide {
  grid-column: span 2;
}

@media (max-width: 720px) {
  .srr__field--wide {
    grid-column: span 1;
  }
}

.srr__label {
  font-size: var(--ot-t-2xs);
  font-weight: 700;
  color: var(--ot-text-faint);
}

.srr__pick {
  position: relative;
  display: flex;
  align-items: center;
  gap: 7px;
  padding-inline: 9px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-sm, 12px);
  background: var(--ot-surface-2);
  color: var(--ot-text-muted);
}

.srr__select,
.srr__input {
  inline-size: 100%;
  min-inline-size: 0;
  padding-block: 8px;
  border: none;
  background: transparent;
  color: var(--ot-text);
  font: inherit;
  font-size: var(--ot-t-sm);
}

.srr__input {
  padding-inline: 9px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-sm, 12px);
  background: var(--ot-surface-2);
}

.srr__select:focus,
.srr__input:focus {
  outline: 2px solid var(--ot-brand-300);
  outline-offset: 1px;
}

.srr__days {
  display: flex;
  flex-wrap: wrap;
  gap: 5px;
}

.srr__day {
  padding: 5px 10px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-2);
  color: var(--ot-text-muted);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.srr__day.is-on {
  border-color: var(--ot-brand-300);
  background: var(--ot-brand-50);
  color: var(--ot-brand-700);
}

.srr__foot {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px;
}

.srr__kind {
  display: flex;
  gap: 3px;
  padding: 3px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-2);
}

.srr__strength {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 5px 11px;
  border: none;
  border-radius: var(--ot-r-pill);
  background: transparent;
  color: var(--ot-text-muted);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.srr__strength.is-on {
  background: var(--ot-surface);
  color: var(--ot-brand-700);
  box-shadow: var(--ot-shadow-sm);
}

.srr__weight {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.srr__range {
  inline-size: 110px;
  accent-color: var(--ot-brand-500);
}

.srr__switch {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  cursor: pointer;
}

.srr__remove {
  margin-inline-start: auto;
  display: grid;
  place-items: center;
  inline-size: 30px;
  block-size: 30px;
  border: 1px solid transparent;
  border-radius: var(--ot-r-sm, 12px);
  background: transparent;
  color: var(--ot-text-faint);
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.srr__remove:hover,
.srr__remove:focus-visible {
  background: color-mix(in srgb, var(--ot-danger, #b91c1c) 10%, transparent);
  color: var(--ot-danger, #b91c1c);
  outline: none;
}

.srr__says,
.srr__issue {
  margin: 0;
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-snug);
}

.srr__says {
  color: var(--ot-text-muted);
}

.srr__issue {
  display: flex;
  align-items: center;
  gap: 6px;
  color: var(--ot-danger, #b91c1c);
  font-weight: 700;
}

@media (prefers-reduced-motion: reduce) {
  .srr,
  .srr__day,
  .srr__strength,
  .srr__remove {
    transition: none;
  }
}
</style>
