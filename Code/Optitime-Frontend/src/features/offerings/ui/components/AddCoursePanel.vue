<template>
  <AppSidePanel
    :close-label="t(`${KEY}.add.close`)"
    :eyebrow="t(`${KEY}.panel.eyebrow`, { term: termName })"
    icon="bi bi-journal-plus"
    :open="open"
    :title="t(`${KEY}.add.title`)"
    tone="violet"
    @close="$emit('close')"
  >
    <template #tools>
      <label class="ap__search">
        <i class="bi bi-search" aria-hidden="true"></i>
        <input
          ref="searchEl"
          type="search"
          spellcheck="false"
          :aria-label="t(`${KEY}.add.search`)"
          :placeholder="t(`${KEY}.add.search`)"
          :value="adder.query"
          @input="$emit('query', $event.target.value)"
        />
        <i v-if="adder.loading" class="bi bi-arrow-repeat ap__spin" aria-hidden="true"></i>
      </label>
    </template>

    <div class="ap">
      <p class="ap__hint">
        <i class="bi bi-lightbulb" aria-hidden="true"></i>
        {{ t(`${KEY}.add.hint`) }}
      </p>
      <p v-if="adder.error" class="ap__error" role="alert">{{ adder.error }}</p>

      <ul v-if="adder.results.length" class="ap__list" :class="{ 'is-busy': adder.loading }">
        <li
          v-for="(course, index) in adder.results"
          :key="course.id"
          :style="{ '--i': Math.min(index, 12) }"
        >
          <code dir="ltr">{{ course.code }}</code>
          <span class="ap__course">
            <strong>{{ localName(course) }}</strong>
            <small>
              <template v-if="course.department">{{ localName(course.department) }}</template>
              <template v-if="course.level">
                · {{ t(`${KEY}.row.year`, { year: course.level }) }}</template
              >
              <template v-if="course.credit_hours">
                · {{ t(`${KEY}.add.hours`, { hours: course.credit_hours }) }}</template
              >
            </small>
          </span>
          <AppButton
            :aria-label="t(`${KEY}.add.offerOne`, { course: course.code })"
            :disabled="Boolean(adder.adding) && adder.adding !== course.id"
            icon="bi bi-plus-lg"
            :loading="adder.adding === course.id"
            @click="$emit('add', course)"
          >
            {{ t(`${KEY}.add.offer`) }}
          </AppButton>
        </li>
      </ul>
      <p v-else-if="!adder.loading" class="ap__none">
        <i class="bi bi-search" aria-hidden="true"></i>
        {{ adder.query ? t(`${KEY}.add.none`) : t(`${KEY}.add.allOffered`) }}
      </p>
    </div>
  </AppSidePanel>
</template>

<script setup>
/**
 * Offering a course by hand: the active courses not yet offered in the term
 * (a cancelled one among them, to offer again), searched by code or name.
 * The course is estimated as soon as it is offered.
 */
import { computed, nextTick, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppSidePanel from '@/components/common/AppSidePanel.vue'
import { KEY } from '@/features/offerings/lib/offerings'
import { localName } from '@/lib/names'

const props = defineProps({
  open: { type: Boolean, default: false },
  term: { type: Object, default: null },
  /** The panel's state: what was typed, the courses found, and the one being offered. */
  adder: { type: Object, required: true },
})

defineEmits(['close', 'query', 'add'])

const { t } = useI18n()

const termName = computed(() => localName(props.term))
const searchEl = ref(null)

// Straight to the search box once the panel is open.
watch(
  () => props.open,
  async (open) => {
    if (!open) return
    await nextTick()
    window.setTimeout(() => searchEl.value?.focus(), 260)
  },
)
</script>

<style scoped>
.ap {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 12px;
}

.ap__search {
  display: flex;
  align-items: center;
  gap: 8px;
  height: 42px;
  padding: 0 12px;
  border: 1px solid var(--ot-border-strong);
  border-radius: 12px;
  background: var(--ot-surface);
  color: var(--ot-text-faint);
}

.ap__search:focus-within {
  border-color: #6366f1;
  box-shadow: var(--ot-ring);
}

.ap__search input {
  flex: 1;
  min-width: 0;
  height: 100%;
  border: none;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
  outline: none;
}

.ap__spin {
  animation: ot-spin 900ms linear infinite;
}

.ap__hint {
  display: flex;
  align-items: flex-start;
  gap: 7px;
  margin: 0;
  padding: 9px 12px;
  border-radius: 10px;
  background: color-mix(in srgb, var(--ot-violet) 7%, var(--ot-surface));
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-snug);
  color: #6d28d9;
}

.ap__error {
  margin: 0;
  padding: 9px 12px;
  border-radius: 10px;
  background: color-mix(in srgb, var(--ot-danger) 8%, var(--ot-surface));
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #be123c;
}

.ap__list {
  display: grid;
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
  transition: opacity var(--ot-d-fast) var(--ot-ease);
}

.ap__list.is-busy {
  opacity: 0.6;
}

.ap__list li {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) auto;
  align-items: center;
  gap: 10px;
  padding: 9px 12px;
  border: 1px solid var(--ot-border);
  border-radius: 12px;
  background: var(--ot-surface);
  animation: ot-settle 360ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 22ms);
}

.ap__list code {
  padding: 3px 8px;
  border-radius: 8px;
  background: #eef2ff;
  color: #3730a3;
  font-size: var(--ot-t-xs);
  font-weight: 600;
}

.ap__course {
  display: grid;
  gap: 1px;
  min-width: 0;
}

.ap__course strong {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.ap__course small {
  font-size: var(--ot-t-2xs);
  color: var(--ot-text-faint);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.ap__none {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  padding: 18px;
  border: 1px dashed var(--ot-border-strong);
  border-radius: 12px;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

@media (max-width: 420px) {
  .ap__list li {
    grid-template-columns: minmax(0, 1fr) auto;
  }

  .ap__list code {
    grid-column: 1 / -1;
    justify-self: start;
  }
}

@media (prefers-reduced-motion: reduce) {
  .ap__list li,
  .ap__spin {
    animation: none;
  }
}
</style>
