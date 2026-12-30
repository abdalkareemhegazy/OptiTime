<template>
  <AppDialog :open="open" :title="t(`${KEY}.form.title`)" @close="$emit('close')">
    <form class="lf" novalidate @submit.prevent="submit">
      <fieldset class="lf__field">
        <legend class="lf__label">{{ t(`${KEY}.form.type`) }}</legend>
        <div class="lf__chips" role="radiogroup">
          <button
            v-for="value in types"
            :key="value"
            type="button"
            role="radio"
            class="chip"
            :class="{ 'is-on': type === value }"
            :aria-checked="type === value ? 'true' : 'false'"
            @click="type = value"
          >
            <i :class="TYPE_ICONS[value]" aria-hidden="true"></i>
            {{ t(`${KEY}.types.${value}`) }}
          </button>
        </div>
      </fieldset>

      <div class="lf__pair">
        <label class="lf__field">
          <span class="lf__label">{{ t(`${KEY}.form.from`) }}</span>
          <input
            v-model="from"
            class="lf__input"
            :class="{ 'is-bad': problems.starts_on }"
            type="date"
            :min="earliest"
            required
          />
          <small v-if="problems.starts_on" class="lf__bad">{{ problems.starts_on }}</small>
        </label>
        <label class="lf__field">
          <span class="lf__label">{{ t(`${KEY}.form.to`) }}</span>
          <input
            v-model="to"
            class="lf__input"
            :class="{ 'is-bad': problems.ends_on }"
            type="date"
            :min="from || earliest"
            :max="latest"
            required
          />
          <small v-if="problems.ends_on" class="lf__bad">{{ problems.ends_on }}</small>
        </label>
      </div>
      <p class="lf__hint">
        <i class="bi bi-calendar-range" aria-hidden="true"></i>
        {{ daysText(span, t) }}
      </p>

      <label class="lf__field">
        <span class="lf__label">{{ t(`${KEY}.form.reason`) }}</span>
        <textarea
          v-model="reason"
          class="lf__input lf__area"
          maxlength="1000"
          rows="2"
          :placeholder="t(`${KEY}.form.reasonPlaceholder`)"
        ></textarea>
      </label>

      <label v-if="teaches && colleagues.length" class="lf__field">
        <span class="lf__label">{{ t(`${KEY}.form.suggest`) }}</span>
        <span class="lf__select">
          <select v-model="suggested">
            <option value="">{{ t(`${KEY}.form.suggestNone`) }}</option>
            <option v-for="person in colleagues" :key="person.id" :value="person.id">
              {{ localName(person) }}
            </option>
          </select>
          <i class="bi bi-chevron-down" aria-hidden="true"></i>
        </span>
        <small class="lf__hint">{{ t(`${KEY}.form.suggestHint`) }}</small>
      </label>

      <!-- The lectures these dates fall on -->
      <section v-if="teaches" class="lf__touch" aria-live="polite">
        <p class="lf__label">
          <i class="bi bi-easel" aria-hidden="true"></i>
          {{ t(`${KEY}.form.touches`) }}
          <span v-if="!previewing && preview" class="lf__count">{{
            lecturesText(preview.count, t)
          }}</span>
        </p>
        <p v-if="previewing" class="lf__hint">
          <i class="bi bi-arrow-repeat lf__spin" aria-hidden="true"></i>
          {{ t(`${KEY}.form.reading`) }}
        </p>
        <template v-else-if="preview">
          <p class="lf__hint">
            {{ preview.count ? t(`${KEY}.form.touchesHint`) : t(`${KEY}.form.touchesNone`) }}
          </p>
          <LeaveLectures v-if="preview.count" class="lf__list" :sittings="preview.sittings" />
        </template>
      </section>

      <p v-if="serverError" class="lf__problem" role="alert">
        <i class="bi bi-exclamation-circle" aria-hidden="true"></i>
        {{ serverError }}
      </p>

      <div class="lf__actions">
        <AppButton type="button" @click="$emit('close')">
          {{ t('common.actions.cancel') }}
        </AppButton>
        <AppButton variant="primary" icon="bi bi-send" :loading="saving" type="submit">
          {{ t(`${KEY}.form.send`) }}
        </AppButton>
      </div>
    </form>
  </AppDialog>
</template>

<script setup>
/**
 * Asking for a leave: its kind, its first and last day, why, and a colleague
 * to suggest for one's lectures; with the lectures these dates fall on, read
 * as the dates change, so it is known before sending what will need a
 * substitute.
 */
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import AppButton from '@/components/common/AppButton.vue'
import AppDialog from '@/components/common/AppDialog.vue'
import { apiErrorCode, apiErrorDetails, describeApiError } from '@/lib/apiErrors'
import { leavesService } from '@/features/leaves/api/leaves.service'
import {
  KEY,
  TYPES,
  TYPE_ICONS,
  daysText,
  lecturesText,
  rangeText,
  today,
} from '@/features/leaves/lib/leaves'
import LeaveLectures from '@/features/leaves/ui/components/LeaveLectures.vue'
import { addDays, daysFromTo } from '@/lib/clock'
import { localName } from '@/lib/names'

const props = defineProps({
  open: { type: Boolean, default: false },
  types: { type: Array, default: () => TYPES },
  /** Whether the person teaches: then their lectures are read, and a colleague can be suggested. */
  teaches: { type: Boolean, default: false },
  colleagues: { type: Array, default: () => [] },
  pastDays: { type: Number, default: 30 },
  maxDays: { type: Number, default: 120 },
})

const emit = defineEmits(['close', 'asked'])
const { t, locale } = useI18n()
const toast = useToast()

const type = ref('annual')
const from = ref(today())
const to = ref(today())
const reason = ref('')
const suggested = ref('')
const saving = ref(false)
const serverError = ref('')
const fieldErrors = reactive({ starts_on: '', ends_on: '' })
const preview = ref(null)
const previewing = ref(false)

const earliest = computed(() => addDays(today(), -props.pastDays))
const latest = computed(() => (from.value ? addDays(from.value, props.maxDays - 1) : ''))
const span = computed(() => daysFromTo(from.value, to.value))

/** What is wrong with the dates, said before sending (and what the server said, after). */
const problems = computed(() => {
  const out = { starts_on: fieldErrors.starts_on, ends_on: fieldErrors.ends_on }
  if (from.value && from.value < earliest.value) out.starts_on = t(`${KEY}.form.tooFarBack`)
  if (from.value && to.value && to.value < from.value) out.ends_on = t(`${KEY}.form.beforeStart`)
  else if (span.value > props.maxDays) out.ends_on = t(`${KEY}.form.tooLong`, { n: props.maxDays })
  return out
})

let previewSeq = 0
let previewTimer = null
async function readPreview() {
  if (
    !props.teaches ||
    !from.value ||
    !to.value ||
    to.value < from.value ||
    span.value > props.maxDays
  ) {
    preview.value = null
    return
  }
  const mine = ++previewSeq
  previewing.value = true
  try {
    const answer = await leavesService.preview(from.value, to.value)
    if (mine === previewSeq) preview.value = answer
  } catch {
    if (mine === previewSeq) preview.value = null
  } finally {
    if (mine === previewSeq) previewing.value = false
  }
}

watch([from, to], ([start, end], [oldStart]) => {
  fieldErrors.starts_on = ''
  fieldErrors.ends_on = ''
  serverError.value = ''
  // Moving the first day keeps the leave as long as it was, or one day.
  if (start && start !== oldStart && (!end || end < start)) to.value = start
  clearTimeout(previewTimer)
  previewTimer = setTimeout(readPreview, 250)
})

watch(
  () => props.open,
  (isOpen) => {
    if (!isOpen) return
    type.value = props.types.includes('annual') ? 'annual' : props.types[0]
    from.value = today()
    to.value = today()
    reason.value = ''
    suggested.value = ''
    serverError.value = ''
    fieldErrors.starts_on = ''
    fieldErrors.ends_on = ''
    readPreview()
  },
)

const FIELD_TEXTS = {
  too_far_back: 'tooFarBack',
  before_start: 'beforeStart',
  too_long: 'tooLong',
}

async function submit() {
  if (problems.value.starts_on || problems.value.ends_on || saving.value) return
  saving.value = true
  serverError.value = ''
  try {
    const leave = await leavesService.ask({
      type: type.value,
      startsOn: from.value,
      endsOn: to.value,
      reason: reason.value.trim(),
      suggestedId: suggested.value,
    })
    toast.success(t(`${KEY}.toasts.asked`))
    emit('asked', leave)
  } catch (error) {
    const code = apiErrorCode(error)
    const errors = error?.data?.errors ?? {}
    for (const field of ['starts_on', 'ends_on']) {
      const why = Array.isArray(errors[field]) ? errors[field][0] : ''
      if (FIELD_TEXTS[why])
        fieldErrors[field] = t(`${KEY}.form.${FIELD_TEXTS[why]}`, { n: props.maxDays })
    }
    if (code === 'HR_LEAVE_OVERLAP') {
      const other = apiErrorDetails(error)
      serverError.value = t(`${KEY}.form.overlaps`, {
        dates: rangeText({ starts_on: other.starts_on, ends_on: other.ends_on }, locale.value),
      })
    } else if (!fieldErrors.starts_on && !fieldErrors.ends_on) {
      serverError.value = describeApiError(error)
    }
  } finally {
    saving.value = false
  }
}

onBeforeUnmount(() => clearTimeout(previewTimer))
</script>

<style scoped>
.lf {
  display: flex;
  flex-direction: column;
  gap: 14px;
}

.lf > * {
  flex: none;
}

.lf__pair {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 150px), 1fr));
  gap: 10px;
}

.lf__field {
  display: flex;
  flex-direction: column;
  gap: 6px;
  min-width: 0;
  margin: 0;
  padding: 0;
  border: 0;
}

.lf__label {
  display: inline-flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
  margin: 0;
  padding: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
}

.lf__count {
  padding: 1px 9px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, #d97706 14%, transparent);
  font-size: var(--ot-t-xs);
  color: #92400e;
}

.lf__input,
.lf__select select {
  width: 100%;
  height: 44px;
  box-sizing: border-box;
  padding: 0 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  color: var(--ot-text);
  font: inherit;
  font-size: var(--ot-t-sm);
}

.lf__input.is-bad {
  border-color: #dc2626;
}

.lf__area {
  height: auto;
  padding: 9px 12px;
  line-height: var(--ot-lh-base);
  resize: vertical;
}

.lf__select {
  position: relative;
  display: flex;
}

.lf__select select {
  padding-inline-end: 34px;
  appearance: none;
}

.lf__select i {
  position: absolute;
  inset-block-start: 50%;
  inset-inline-end: 12px;
  transform: translateY(-50%);
  font-size: 11px;
  color: var(--ot-text-muted);
  pointer-events: none;
}

.lf__input:focus,
.lf__select select:focus {
  outline: none;
  border-color: #059669;
  box-shadow: 0 0 0 3px color-mix(in srgb, #059669 18%, transparent);
}

.lf__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.chip {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 7px 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  color: var(--ot-text);
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    border-color var(--ot-d-fast) var(--ot-ease);
}

.chip:hover {
  border-color: #059669;
}

.chip.is-on {
  border-color: transparent;
  background: linear-gradient(120deg, #059669, #0d9488);
  color: #fff;
}

.chip:focus-visible {
  outline: 2px solid #059669;
  outline-offset: 2px;
}

.lf__hint {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}

.lf__bad {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #b91c1c;
}

.lf__touch {
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding: 12px 14px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface-2);
}

.lf__list {
  max-height: 260px;
  overflow-y: auto;
  padding-inline-end: 2px;
}

.lf__spin {
  animation: ot-spin 0.9s linear infinite;
}

.lf__problem {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  margin: 0;
  padding: 10px 12px;
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, #dc2626 9%, var(--ot-surface));
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: #b91c1c;
}

.lf__actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 8px;
}

@media (prefers-reduced-motion: reduce) {
  .lf__spin {
    animation: none;
  }

  .chip {
    transition: none;
  }
}
</style>
