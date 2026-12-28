<template>
  <AppSidePanel
    :close-label="t(`${KEY}.panel.close`)"
    :eyebrow="t(`${KEY}.panel.eyebrow`, { term: termName })"
    icon="bi bi-journal-arrow-up"
    :open="open"
    :title="title"
    tone="violet"
    @close="$emit('close')"
  >
    <template v-if="offering" #chips>
      <span v-if="offering.departmentName" class="re__chip">
        <i class="bi bi-diagram-3" aria-hidden="true"></i>
        {{ offering.departmentName }}
      </span>
      <span class="re__chip">
        <i :class="STATUS_ICONS[offering.status]" aria-hidden="true"></i>
        {{ t(`${KEY}.status.${offering.status}`) }}
      </span>
      <span v-if="shownSource(offering)" class="re__chip">
        <i :class="SOURCE_ICONS[offering.source] ?? SOURCE_ICONS.manual" aria-hidden="true"></i>
        {{ t(`${KEY}.source.${offering.source}`) }}
      </span>
    </template>

    <p v-if="loading" class="op__wait">
      <i class="bi bi-arrow-repeat op__spin" aria-hidden="true"></i>
      {{ t(`${KEY}.panel.loading`) }}
    </p>
    <p v-else-if="error" class="op__error" role="alert">{{ t(error) }}</p>

    <div v-else-if="offering" class="op">
      <!-- Where the figures stand -->
      <p v-if="offering.status === 'cancelled'" class="op__notice is-muted">
        <i class="bi bi-slash-circle" aria-hidden="true"></i>
        {{ t(`${KEY}.panel.cancelledNote`) }}
      </p>
      <p v-else-if="offering.status === 'confirmed'" class="op__notice is-ok">
        <i class="bi bi-patch-check-fill" aria-hidden="true"></i>
        <span>
          {{ t(`${KEY}.panel.confirmedNote`) }}
          <small v-if="offering.confirmed_at">
            {{
              confirmerName
                ? t(`${KEY}.panel.confirmedBy`, {
                    when: when(offering.confirmed_at),
                    name: confirmerName,
                  })
                : t(`${KEY}.panel.confirmedAt`, { when: when(offering.confirmed_at) })
            }}
          </small>
        </span>
      </p>
      <p v-if="offering.adjusted && offering.status !== 'cancelled'" class="op__notice is-violet">
        <i class="bi bi-sliders" aria-hidden="true"></i>
        {{ t(`${KEY}.panel.adjustedNote`) }}
      </p>
      <p v-if="offering.flags.includes('not_estimated')" class="op__notice is-warn">
        <i class="bi bi-question-circle" aria-hidden="true"></i>
        {{ t(`${KEY}.panel.notEstimated`) }}
      </p>
      <p v-if="offering.flags.includes('no_students')" class="op__notice is-warn">
        <i class="bi bi-person-dash" aria-hidden="true"></i>
        {{ t(`${KEY}.panel.noStudents`) }}
      </p>

      <DemandBreakdown v-if="offering.estimate" :estimate="offering.estimate" />

      <!-- The figures: adjusted while a draft, read otherwise -->
      <section class="op__card">
        <h3 class="op__h">
          <i class="bi bi-123" aria-hidden="true"></i>
          {{ t(`${KEY}.panel.figures`) }}
        </h3>

        <form v-if="editable" class="op__form" novalidate @submit.prevent="$emit('save')">
          <div class="op__grid">
            <FigureStepper
              :changed="differs('expected_students')"
              icon="bi bi-people"
              input-id="offering-expected"
              :label="t(`${KEY}.panel.fields.expected`)"
              :max="LIMITS.students"
              :model-value="form.expected_students"
              @update:model-value="$emit('field', 'expected_students', $event)"
            />
            <FigureStepper
              :changed="differs('planned_theory_sections')"
              icon="bi bi-easel"
              input-id="offering-theory"
              :label="t(`${KEY}.panel.fields.theory`)"
              :max="LIMITS.sections"
              :model-value="form.planned_theory_sections"
              @update:model-value="$emit('field', 'planned_theory_sections', $event)"
            />
            <FigureStepper
              :changed="differs('planned_lab_sections')"
              icon="bi bi-pc-display"
              input-id="offering-lab"
              :label="t(`${KEY}.panel.fields.lab`)"
              :max="LIMITS.sections"
              :model-value="form.planned_lab_sections"
              @update:model-value="$emit('field', 'planned_lab_sections', $event)"
            />
          </div>
          <label class="op__notes-label" for="offering-notes">
            {{ t(`${KEY}.panel.fields.notes`) }}
          </label>
          <textarea
            id="offering-notes"
            class="op__notes-input"
            :maxlength="LIMITS.notes"
            :placeholder="t(`${KEY}.panel.fields.notesHint`)"
            rows="3"
            :value="form.notes"
            @input="$emit('field', 'notes', $event.target.value)"
          ></textarea>
          <p v-if="formError" class="op__form-error" role="alert">{{ formError }}</p>
          <div class="op__form-actions">
            <button
              v-if="offering.adjusted && offering.estimate"
              type="button"
              class="op__link"
              :disabled="Boolean(busy)"
              @click="$emit('back-to-estimate')"
            >
              <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
              {{ t(`${KEY}.panel.backToEstimate`) }}
            </button>
            <AppButton
              :disabled="!dirty"
              icon="bi bi-check2"
              :loading="busy === 'save'"
              type="submit"
              variant="primary"
            >
              {{ t(`${KEY}.panel.save`) }}
            </AppButton>
          </div>
        </form>

        <template v-else>
          <dl class="op__facts">
            <div>
              <dt>{{ t(`${KEY}.panel.fields.expected`) }}</dt>
              <dd>{{ offering.expected }}</dd>
            </div>
            <div>
              <dt>{{ t(`${KEY}.panel.fields.theory`) }}</dt>
              <dd>{{ offering.planned.theory }}</dd>
            </div>
            <div>
              <dt>{{ t(`${KEY}.panel.fields.lab`) }}</dt>
              <dd>{{ offering.planned.lab }}</dd>
            </div>
          </dl>
          <figure v-if="offering.notes" class="op__quote">
            <figcaption>{{ t(`${KEY}.panel.fields.notes`) }}</figcaption>
            <blockquote>{{ offering.notes }}</blockquote>
          </figure>
        </template>
      </section>

      <!-- The sections the course has now, against those planned -->
      <section class="op__card">
        <h3 class="op__h">
          <i class="bi bi-collection" aria-hidden="true"></i>
          {{ t(`${KEY}.panel.sectionsNow`) }}
        </h3>
        <ul class="op__kinds">
          <li
            v-for="kind in ['theory', 'lab']"
            :key="kind"
            :class="{ 'is-short': offering.missing[kind] > 0 }"
          >
            <span>{{ t(`${KEY}.kinds.${kind}`) }}</span>
            <span class="op__kind-figures">
              {{
                t(`${KEY}.panel.existingPlanned`, {
                  existing: offering.existing[kind],
                  planned: offering.planned[kind],
                })
              }}
            </span>
          </li>
        </ul>
        <p v-if="offering.flags.includes('gap')" class="op__notice is-warn">
          <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
          {{ t(`${KEY}.panel.gap`) }}
        </p>
        <RouterLink
          v-if="canSeeSections && term"
          class="op__link"
          :to="{ name: 'sections', query: { semester: term.id, course: offering.code } }"
        >
          <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>
          {{ t(`${KEY}.panel.openSections`) }}
        </RouterLink>
      </section>

      <!-- When it last ran -->
      <section class="op__card">
        <h3 class="op__h">
          <i class="bi bi-clock-history" aria-hidden="true"></i>
          {{ t(`${KEY}.panel.history`) }}
        </h3>
        <ul v-if="history.length" class="op__history">
          <li v-for="item in history" :key="item.semester_id">
            <span class="op__history-term">{{ localName(item) }}</span>
            <span class="op__history-figures">
              {{
                t(`${KEY}.panel.historyLine`, { students: item.students, sections: item.sections })
              }}
            </span>
          </li>
        </ul>
        <p v-else class="op__empty">{{ t(`${KEY}.panel.noHistory`) }}</p>
      </section>

      <p v-if="offering.estimated_at" class="op__stamp">
        <i class="bi bi-stopwatch" aria-hidden="true"></i>
        {{ t(`${KEY}.panel.estimatedAt`, { when: when(offering.estimated_at) }) }}
      </p>
    </div>

    <template v-if="offering" #foot>
      <div class="op__foot">
        <AppButton
          v-if="can.manage && offering.status === 'draft'"
          icon="bi bi-slash-circle"
          :loading="busy === 'cancel'"
          :disabled="Boolean(busy) && busy !== 'cancel'"
          variant="danger"
          @click="$emit('step', 'cancel')"
        >
          {{ t(`${KEY}.panel.actions.cancel`) }}
        </AppButton>
        <AppButton
          v-if="can.manage && offering.status === 'cancelled'"
          icon="bi bi-arrow-counterclockwise"
          :loading="busy === 'restore'"
          :disabled="Boolean(busy) && busy !== 'restore'"
          @click="$emit('step', 'restore')"
        >
          {{ t(`${KEY}.panel.actions.restore`) }}
        </AppButton>
        <AppButton
          v-if="can.confirm && offering.status === 'confirmed'"
          icon="bi bi-unlock"
          :loading="busy === 'reopen'"
          :disabled="Boolean(busy) && busy !== 'reopen'"
          @click="$emit('step', 'reopen')"
        >
          {{ t(`${KEY}.panel.actions.reopen`) }}
        </AppButton>
        <span class="op__spacer"></span>
        <AppButton variant="quiet" @click="$emit('close')">
          {{ t(`${KEY}.panel.close`) }}
        </AppButton>
        <AppButton
          v-if="can.confirm && offering.status === 'draft'"
          icon="bi bi-patch-check"
          :loading="busy === 'confirm'"
          :disabled="(Boolean(busy) && busy !== 'confirm') || dirty"
          :title="dirty ? t(`${KEY}.panel.saveFirst`) : ''"
          variant="primary"
          @click="$emit('confirm')"
        >
          {{ t(`${KEY}.panel.actions.confirm`) }}
        </AppButton>
      </div>
    </template>
  </AppSidePanel>
</template>

<script setup>
/**
 * One course offered in the term: how its demand was estimated, its figures
 * (adjusted by hand while a draft), the sections the course has against
 * those planned, when it last ran, and what may be done to it next.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppSidePanel from '@/components/common/AppSidePanel.vue'
import { relativeTime } from '@/lib/relativeTime'
import {
  KEY,
  LIMITS,
  shownSource,
  SOURCE_ICONS,
  STATUS_ICONS,
} from '@/features/offerings/lib/offerings'
import DemandBreakdown from '@/features/offerings/ui/components/DemandBreakdown.vue'
import FigureStepper from '@/features/offerings/ui/components/FigureStepper.vue'
import { useAuthStore } from '@/store/auth.store'
import { localName } from '@/lib/names'

const props = defineProps({
  open: { type: Boolean, default: false },
  loading: { type: Boolean, default: false },
  error: { type: String, default: '' },
  /** The offering, decorated, once read. */
  offering: { type: Object, default: null },
  /** The list's line, for the title while the offering loads. */
  row: { type: Object, default: null },
  term: { type: Object, default: null },
  can: { type: Object, default: () => ({ manage: false, confirm: false }) },
  form: { type: Object, required: true },
  formError: { type: String, default: '' },
  dirty: { type: Boolean, default: false },
  /** The action under way: save, cancel, restore, reopen or confirm. */
  busy: { type: String, default: '' },
})

defineEmits(['close', 'field', 'save', 'back-to-estimate', 'step', 'confirm'])

const { t, locale } = useI18n()

const title = computed(() => {
  const source = props.offering ?? props.row
  if (!source) return ''
  return [source.code, source.courseName].filter(Boolean).join(' — ')
})

const termName = computed(() => localName(props.term))

const authStore = useAuthStore()
/** The course's sections are a page of their own (Phase 6, step 4). */
const canSeeSections = computed(() => authStore.hasPermission('sections.view'))

/** Who confirmed the figures, by the name the interface's language uses. */
const confirmerName = computed(() => {
  const by = props.offering?.confirmed_by
  if (!by) return ''
  const name = String(by.name ?? '').trim()
  const nameEn = String(by.name_en ?? '').trim()
  return locale.value === 'en' ? nameEn || name : name || nameEn
})

const editable = computed(() => props.can.manage && props.offering?.status === 'draft')

const history = computed(() =>
  Array.isArray(props.offering?.estimate?.history) ? props.offering.estimate.history : [],
)

/** Whether a figure as typed differs from the estimate. */
function differs(field) {
  const estimate = props.offering?.estimate
  if (!estimate) return false
  const value = Number(props.form[field])
  if (field === 'expected_students') return value !== Number(estimate.expected)
  if (field === 'planned_theory_sections') return value !== Number(estimate.sections?.theory)
  return value !== Number(estimate.sections?.lab)
}

function when(value) {
  return relativeTime(value, locale.value)
}
</script>

<style scoped>
.op {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 14px;
}

.op__wait,
.op__error {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

.op__error {
  color: #be123c;
  font-weight: 600;
}

.op__spin {
  animation: ot-spin 900ms linear infinite;
}

.op__notice {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  margin: 0;
  padding: 10px 13px;
  border-radius: 11px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  line-height: var(--ot-lh-snug);
}

.op__notice > span {
  display: grid;
  gap: 2px;
}

.op__notice small {
  font-weight: 600;
  opacity: 0.85;
}

.op__notice.is-ok {
  background: color-mix(in srgb, var(--ot-emerald) 11%, var(--ot-surface));
  color: #047857;
}

.op__notice.is-warn {
  background: color-mix(in srgb, var(--ot-amber) 12%, var(--ot-surface));
  color: #92400e;
}

.op__notice.is-violet {
  background: color-mix(in srgb, var(--ot-violet) 9%, var(--ot-surface));
  color: #6d28d9;
}

.op__notice.is-muted {
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
}

.op__card {
  display: grid;
  gap: 10px;
  padding: 14px 16px;
  border: 1px solid var(--ot-border);
  border-radius: 14px;
  background: var(--ot-surface);
}

.op__h {
  display: flex;
  align-items: center;
  gap: 7px;
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
}

.op__form {
  display: grid;
  gap: 10px;
}

.op__grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 10px;
}

.op__notes-label {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.op__notes-input {
  width: 100%;
  padding: 9px 12px;
  border: 1px solid var(--ot-border-strong);
  border-radius: 12px;
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
  resize: vertical;
}

.op__notes-input:focus {
  outline: none;
  border-color: #6366f1;
  box-shadow: var(--ot-ring);
}

.op__form-error {
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #be123c;
}

.op__form-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: flex-end;
  gap: 8px;
}

.op__link {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  margin-inline-end: auto;
  padding: 0;
  border: none;
  background: none;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #6d28d9;
  cursor: pointer;
}

.op__link:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.op__link:focus-visible {
  outline: none;
  text-decoration: underline;
}

.op__facts {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 8px;
  margin: 0;
}

.op__facts > div {
  display: grid;
  gap: 2px;
  padding: 10px 12px;
  border: 1px solid var(--ot-border);
  border-radius: 12px;
  background: var(--ot-surface-2);
}

.op__facts dt {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-faint);
}

.op__facts dd {
  margin: 0;
  font-size: var(--ot-t-lg);
  font-weight: 700;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.op__quote {
  margin: 0;
  padding: 10px 13px;
  border-inline-start: 3px solid #8b5cf6;
  border-radius: 10px;
  background: color-mix(in srgb, var(--ot-violet) 6%, var(--ot-surface));
}

.op__quote figcaption {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: #6d28d9;
}

.op__quote blockquote {
  margin: 4px 0 0;
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
  white-space: pre-line;
  overflow-wrap: anywhere;
}

.op__kinds,
.op__history {
  display: grid;
  gap: 5px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.op__kinds li,
.op__history li {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 4px 10px;
  padding: 7px 10px;
  border-radius: 9px;
  background: var(--ot-surface-2);
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.op__kinds li > span:first-child,
.op__link {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  justify-self: start;
  border-radius: 6px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #6d28d9;
  text-decoration: none;
}

.op__link:hover {
  text-decoration: underline;
}

.op__link:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.op__history-term {
  font-weight: 600;
  color: var(--ot-text);
}

.op__kinds li.is-short {
  background: color-mix(in srgb, var(--ot-amber) 11%, var(--ot-surface));
  color: #92400e;
}

.op__kind-figures,
.op__history-figures {
  font-variant-numeric: tabular-nums;
}

.op__empty {
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

.op__stamp {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: var(--ot-t-2xs);
  color: var(--ot-text-faint);
}

.op__foot {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}

.op__spacer {
  flex: 1;
}

@media (max-width: 520px) {
  .op__grid,
  .op__facts {
    grid-template-columns: minmax(0, 1fr);
  }

  .op__spacer {
    display: none;
  }

  .op__foot {
    justify-content: flex-end;
  }
}

@media (prefers-reduced-motion: reduce) {
  .op__spin {
    animation: none;
  }
}
</style>
