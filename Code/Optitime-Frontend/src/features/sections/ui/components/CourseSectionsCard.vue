<template>
  <section class="cs" :style="{ '--d': Math.min(index, 10) }">
    <header class="cs__head">
      <span class="cs__code" dir="ltr">{{ course.code }}</span>
      <div class="cs__title">
        <h3 class="cs__name">{{ course.courseName }}</h3>
        <span class="cs__meta">
          <span v-if="course.departmentName">{{ course.departmentName }}</span>
          <span v-if="course.offering_status === 'draft'" class="cs__draft">
            {{ t(`${KEY}.course.offeringDraft`) }}
          </span>
        </span>
      </div>

      <dl class="cs__figures">
        <div>
          <dt>{{ t(`${KEY}.course.expected`) }}</dt>
          <dd>{{ course.expected }}</dd>
        </div>
        <div v-for="kind in kinds" :key="kind" :class="{ 'is-short': course.short.includes(kind) }">
          <dt>
            <i :class="COMPONENT_ICONS[kind]" aria-hidden="true"></i>
            {{ t(`${KEY}.components.${kind}`) }}
          </dt>
          <dd>
            {{ course.existing[kind] }}
            <small v-if="kind !== 'tutorial' && course.planned[kind] > 0">
              / {{ t(`${KEY}.course.planned`, { count: course.planned[kind] }) }}
            </small>
          </dd>
          <dd class="cs__seats">{{ t(`${KEY}.course.seats`, { count: course.seats[kind] }) }}</dd>
        </div>
      </dl>

      <div v-if="canCreate" class="cs__actions">
        <AppButton
          v-if="course.missingTotal > 0"
          icon="bi bi-magic"
          :loading="busy === `plan:${course.offering_id}`"
          :disabled="Boolean(busy) && busy !== `plan:${course.offering_id}`"
          variant="primary"
          @click="$emit('plan')"
        >
          {{ t(`${KEY}.course.plan`, { count: course.missingTotal }) }}
        </AppButton>
        <AppButton
          v-if="course.copyable"
          icon="bi bi-copy"
          :loading="busy === `copy:${course.offering_id}`"
          :disabled="Boolean(busy) && busy !== `copy:${course.offering_id}`"
          @click="$emit('copy')"
        >
          {{ t(`${KEY}.course.copy`) }}
        </AppButton>
        <div class="cs__add" role="group" :aria-label="t(`${KEY}.course.addLabel`)">
          <button
            v-for="kind in addable"
            :key="kind"
            type="button"
            class="cs__add-btn"
            :disabled="Boolean(busy)"
            :title="t(`${KEY}.course.add`, { kind: t(`${KEY}.components.${kind}`) })"
            @click="$emit('add', kind)"
          >
            <i class="bi bi-plus-lg" aria-hidden="true"></i>
            {{ t(`${KEY}.components.${kind}`) }}
          </button>
        </div>
      </div>
    </header>

    <p v-if="course.short.length" class="cs__warn">
      <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
      {{ t(`${KEY}.course.short`, { expected: course.expected }) }}
    </p>

    <ul v-if="course.sections.length" class="cs__list">
      <SectionRow
        v-for="(section, i) in course.sections"
        :key="section.id"
        :index="i"
        :section="section"
        @open="$emit('open', section.id)"
      />
    </ul>
    <p v-else class="cs__empty">
      {{ course.total ? t(`${KEY}.course.allFiltered`) : t(`${KEY}.course.none`) }}
    </p>
  </section>
</template>

<script setup>
/**
 * One offered course in the term with its sections: the students it is
 * expected to draw, its sections of each kind against those planned and the
 * seats they give, what to make next, and the sections themselves.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import { COMPONENT_ICONS, KEY } from '@/features/sections/lib/sections'
import SectionRow from '@/features/sections/ui/components/SectionRow.vue'

const props = defineProps({
  course: { type: Object, required: true },
  index: { type: Number, default: 0 },
  canCreate: { type: Boolean, default: false },
  busy: { type: String, default: '' },
})

defineEmits(['open', 'plan', 'copy', 'add'])

const { t } = useI18n()

/** The kinds worth a figure: theory and lab, a tutorial only when there is one. */
const kinds = computed(() =>
  ['theory', 'lab', 'tutorial'].filter(
    (kind) =>
      kind === 'theory' ||
      props.course.existing?.[kind] > 0 ||
      (kind === 'lab' && props.course.planned?.lab > 0),
  ),
)

const addable = ['theory', 'lab', 'tutorial']
</script>

<style scoped>
.cs {
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-sm);
  overflow: hidden;
  animation: ot-settle 460ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--d) * 40ms);
}

.cs__head {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) auto;
  grid-template-areas:
    'code title actions'
    'figures figures figures';
  align-items: center;
  gap: 10px 14px;
  padding: 14px 16px;
  background:
    radial-gradient(
      circle at 100% 0,
      color-mix(in srgb, #2dd4bf 12%, transparent),
      transparent 55%
    ),
    var(--ot-surface);
  border-bottom: 1px solid var(--ot-border-soft);
}

.cs__code {
  grid-area: code;
  display: grid;
  place-items: center;
  height: 36px;
  padding: 0 10px;
  border-radius: 11px;
  background: linear-gradient(135deg, #f0fdfa, #ccfbf1);
  color: #115e59;
  font-family: ui-monospace, 'SFMono-Regular', Menlo, Consolas, monospace;
  font-size: var(--ot-t-sm);
  font-weight: 600;
}

.cs__title {
  grid-area: title;
  min-width: 0;
}

.cs__name {
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 700;
  color: var(--ot-text);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.cs__meta {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

.cs__draft {
  padding: 0 7px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--ot-amber) 16%, transparent);
  color: #92400e;
  font-weight: 600;
}

.cs__figures {
  grid-area: figures;
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin: 0;
}

.cs__figures > div {
  display: grid;
  gap: 1px;
  min-width: 96px;
  padding: 7px 11px;
  border: 1px solid var(--ot-border);
  border-radius: 11px;
  background: var(--ot-surface-2);
}

.cs__figures > div.is-short {
  border-color: color-mix(in srgb, var(--ot-amber) 55%, transparent);
  background: color-mix(in srgb, var(--ot-amber) 9%, var(--ot-surface));
}

.cs__figures dt {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-faint);
}

.cs__figures dd {
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 700;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.cs__figures dd small {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-faint);
}

.cs__figures dd.cs__seats {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.cs__actions {
  grid-area: actions;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: flex-end;
  gap: 6px;
}

.cs__add {
  display: inline-flex;
  border: 1px solid var(--ot-border-strong);
  border-radius: 10px;
  overflow: hidden;
}

.cs__add-btn {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  height: 34px;
  padding: 0 10px;
  border: none;
  border-inline-start: 1px solid var(--ot-border);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #0f766e;
  cursor: pointer;
}

.cs__add-btn:first-child {
  border-inline-start: none;
}

.cs__add-btn:hover:not(:disabled) {
  background: color-mix(in srgb, #14b8a6 9%, var(--ot-surface));
}

.cs__add-btn:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.cs__add-btn:focus-visible {
  outline: none;
  box-shadow: inset var(--ot-ring);
}

.cs__warn {
  display: flex;
  align-items: center;
  gap: 7px;
  margin: 0;
  padding: 8px 16px;
  background: color-mix(in srgb, var(--ot-amber) 10%, var(--ot-surface));
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #92400e;
}

.cs__list {
  margin: 0;
  padding: 0;
  list-style: none;
}

.cs__list > :first-child {
  border-top: none;
}

.cs__empty {
  margin: 0;
  padding: 16px;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

@media (max-width: 760px) {
  .cs__head {
    grid-template-columns: auto minmax(0, 1fr);
    grid-template-areas:
      'code title'
      'figures figures'
      'actions actions';
  }

  .cs__actions {
    justify-content: flex-start;
  }
}

@media (max-width: 420px) {
  .cs__figures > div {
    flex: 1 1 calc(50% - 8px);
    min-width: 0;
  }

  .cs__add {
    flex: 1 1 100%;
  }

  .cs__add-btn {
    flex: 1;
    justify-content: center;
  }
}

@media (prefers-reduced-motion: reduce) {
  .cs {
    animation: none;
  }
}
</style>
