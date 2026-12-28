<template>
  <div class="cm">
    <!-- Writing one, on the whole version or on the chosen lecture -->
    <form v-if="canWrite" class="cm__write" @submit.prevent="send">
      <label class="cm__label" :for="`${uid}-body`">{{ t(`${KEY}.comments.write`) }}</label>
      <div
        v-if="lecture"
        class="cm__target"
        role="radiogroup"
        :aria-label="t(`${KEY}.comments.on`)"
      >
        <button
          type="button"
          role="radio"
          class="cm__target-btn"
          :class="{ 'is-on': !onLecture }"
          :aria-checked="!onLecture ? 'true' : 'false'"
          @click="onLecture = false"
        >
          <i class="bi bi-layers" aria-hidden="true"></i>
          {{ t(`${KEY}.comments.wholeVersion`) }}
        </button>
        <button
          type="button"
          role="radio"
          class="cm__target-btn"
          :class="{ 'is-on': onLecture }"
          :aria-checked="onLecture ? 'true' : 'false'"
          @click="onLecture = true"
        >
          <i class="bi bi-pin-angle" aria-hidden="true"></i>
          <bdi>{{ lecture.label }}</bdi>
        </button>
      </div>
      <textarea
        :id="`${uid}-body`"
        v-model="body"
        class="cm__input"
        :maxlength="LIMITS.comment"
        :placeholder="t(`${KEY}.comments.placeholder`)"
        rows="3"
        @keydown.ctrl.enter.prevent="send"
        @keydown.meta.enter.prevent="send"
      ></textarea>
      <div class="cm__write-foot">
        <span class="cm__counter" :class="{ 'is-near': body.length > LIMITS.comment * 0.9 }">
          {{ t(`${KEY}.comments.counter`, { count: body.length, max: LIMITS.comment }) }}
        </span>
        <AppButton
          :disabled="!body.trim()"
          icon="bi bi-chat-left-text"
          :loading="busy === 'add'"
          type="submit"
          variant="primary"
        >
          {{ t(`${KEY}.comments.send`) }}
        </AppButton>
      </div>
    </form>
    <p v-else-if="readOnlyNote" class="cm__ro">
      <i class="bi bi-lock" aria-hidden="true"></i>
      {{ readOnlyNote }}
    </p>

    <!-- Which ones -->
    <div
      v-if="comments.length"
      class="cm__filters"
      role="group"
      :aria-label="t(`${KEY}.comments.title`)"
    >
      <button
        v-for="option in filters"
        :key="option.id"
        type="button"
        class="cm__filter"
        :class="{ 'is-on': filter === option.id }"
        :aria-pressed="filter === option.id ? 'true' : 'false'"
        @click="filter = option.id"
      >
        {{ option.label }}
        <span class="cm__filter-count">{{ option.count }}</span>
      </button>
    </div>

    <div v-if="loading && !comments.length" class="cm__wait" aria-busy="true">
      <span v-for="n in 3" :key="n" :style="{ '--i': n }"></span>
    </div>

    <p v-else-if="!shown.length" class="cm__empty">
      <i class="bi bi-chat-square-dots" aria-hidden="true"></i>
      {{ emptyText }}
    </p>

    <transition-group v-else name="cm-list" tag="ul" class="cm__list">
      <li
        v-for="comment in shown"
        :key="comment.id"
        class="cm__item"
        :class="{ 'is-resolved': comment.resolved, 'is-mine': mine(comment) }"
      >
        <span class="cm__avatar" aria-hidden="true">{{ initial(comment) }}</span>
        <div class="cm__main">
          <p class="cm__meta">
            <strong>{{ authorName(comment) }}</strong>
            <span>{{ shortDateTime(comment.created_at) }}</span>
            <span class="cm__state" :class="comment.resolved ? 'is-done' : 'is-open'">
              {{ comment.resolved ? t(`${KEY}.comments.resolved`) : t(`${KEY}.comments.open`) }}
            </span>
          </p>
          <button
            v-if="comment.lecture"
            type="button"
            class="cm__pin"
            :title="t(`${KEY}.comments.goToLecture`)"
            @click="$emit('focus', comment.lecture.id)"
          >
            <i class="bi bi-pin-angle-fill" aria-hidden="true"></i>
            <bdi>{{ pinLabel(comment.lecture) }}</bdi>
          </button>
          <p v-else class="cm__pin is-flat">
            <i class="bi bi-layers" aria-hidden="true"></i>
            {{ t(`${KEY}.comments.unpinned`) }}
          </p>
          <p class="cm__body">{{ comment.body }}</p>
          <p v-if="comment.resolved && comment.resolved_by" class="cm__resolver">
            <i class="bi bi-check2-all" aria-hidden="true"></i>
            {{
              t(`${KEY}.comments.resolvedBy`, {
                name: localName(comment.resolved_by),
                when: shortDateTime(comment.resolved_at),
              })
            }}
          </p>
          <div v-if="canWrite || mine(comment)" class="cm__actions">
            <button
              v-if="canWrite"
              type="button"
              class="cm__act"
              :disabled="busy === `resolve:${comment.id}`"
              @click="$emit('resolve', comment, !comment.resolved)"
            >
              <i
                :class="comment.resolved ? 'bi bi-arrow-counterclockwise' : 'bi bi-check2'"
                aria-hidden="true"
              ></i>
              {{ comment.resolved ? t(`${KEY}.comments.reopen`) : t(`${KEY}.comments.resolve`) }}
            </button>
            <button
              v-if="mine(comment)"
              type="button"
              class="cm__act is-danger"
              :disabled="busy === `remove:${comment.id}`"
              @click="$emit('remove', comment)"
            >
              <i class="bi bi-trash3" aria-hidden="true"></i>
              {{ t(`${KEY}.comments.remove`) }}
            </button>
          </div>
        </div>
      </li>
    </transition-group>
  </div>
</template>

<script setup>
/**
 * A version's review comments (Phase 6, step 5): written on the whole
 * version or pinned to one of its lectures, marked done once dealt with and
 * reopened if not, deleted by their author only. A pinned one shows its
 * lecture, which can be found on the timetable from here.
 */
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import { KEY, lectureLabel, LIMITS } from '@/features/schedule-versions/lib/versions'
import { localName } from '@/lib/names'
import { shortDateTime } from '@/lib/formats'

const props = defineProps({
  comments: { type: Array, default: () => [] },
  loading: { type: Boolean, default: false },
  /** Comments may be written, marked done and reopened. */
  canWrite: { type: Boolean, default: false },
  currentUserId: { type: String, default: '' },
  /** The lecture chosen on the timetable: { id, label }, or null. */
  lecture: { type: Object, default: null },
  /** '' | 'add' | 'resolve:<id>' | 'remove:<id>' */
  busy: { type: String, default: '' },
  /** Why none can be written, when that is worth saying. */
  readOnlyNote: { type: String, default: '' },
})

const emit = defineEmits(['add', 'resolve', 'remove', 'focus'])

const { t, locale } = useI18n()
const uid = `cm-${Math.random().toString(36).slice(2, 8)}`

const body = ref('')
const onLecture = ref(Boolean(props.lecture))
const filter = ref('all')

// A lecture just chosen is what the next comment is about.
watch(
  () => props.lecture?.id,
  (id) => {
    onLecture.value = Boolean(id)
    if (!id && filter.value === 'lecture') filter.value = 'all'
  },
)

const openCount = computed(() => props.comments.filter((item) => !item.resolved).length)
const lectureCount = computed(() =>
  props.lecture ? props.comments.filter((item) => item.lecture?.id === props.lecture.id).length : 0,
)

const filters = computed(() => {
  const list = [
    { id: 'all', label: t(`${KEY}.comments.showAll`), count: props.comments.length },
    { id: 'open', label: t(`${KEY}.comments.showOpen`), count: openCount.value },
  ]
  if (props.lecture) {
    list.push({ id: 'lecture', label: t(`${KEY}.comments.showLecture`), count: lectureCount.value })
  }
  return list
})

const shown = computed(() => {
  if (filter.value === 'open') return props.comments.filter((item) => !item.resolved)
  if (filter.value === 'lecture' && props.lecture) {
    return props.comments.filter((item) => item.lecture?.id === props.lecture.id)
  }
  return props.comments
})

const emptyText = computed(() => {
  if (filter.value === 'open') return t(`${KEY}.comments.emptyOpen`)
  if (filter.value === 'lecture') return t(`${KEY}.comments.emptyLecture`)
  return t(`${KEY}.comments.empty`)
})

function mine(comment) {
  return Boolean(props.currentUserId) && comment.author_id === props.currentUserId
}

function authorName(comment) {
  return mine(comment) ? t(`${KEY}.comments.you`) : localName(comment.author) || '—'
}

/** The first letter that names them: past a title («د.») and the article «ال». */
function initial(comment) {
  const words = localName(comment.author)
    .split(/\s+/)
    .filter((word) => word && !word.endsWith('.'))
  const word = words[0] ?? ''
  return (word.startsWith('ال') && word.length > 2 ? word.slice(2) : word).charAt(0) || '?'
}

function pinLabel(lecture) {
  return lectureLabel(lecture, locale.value)
}

function send() {
  const text = body.value.trim()
  if (!text || props.busy === 'add') return
  emit('add', { body: text, lectureId: onLecture.value && props.lecture ? props.lecture.id : null })
}

/** Cleared by the parent once the comment is saved, so a refusal keeps what was typed. */
function clear() {
  body.value = ''
}

defineExpose({ clear })
</script>

<style scoped>
.cm {
  display: grid;
  gap: 12px;
}

.cm__write {
  display: grid;
  gap: 8px;
  padding: 12px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface-2);
}

.cm__label {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.cm__target {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.cm__target-btn {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  max-width: 100%;
  min-height: 30px;
  padding: 4px 11px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  text-align: start;
  cursor: pointer;
}

.cm__target-btn bdi {
  overflow-wrap: anywhere;
}

.cm__target-btn.is-on {
  border-color: color-mix(in srgb, #7c3aed 45%, transparent);
  background: color-mix(in srgb, #7c3aed 10%, var(--ot-surface));
  color: #6d28d9;
}

.cm__target-btn:focus-visible,
.cm__filter:focus-visible,
.cm__pin:focus-visible,
.cm__act:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.cm__input {
  width: 100%;
  box-sizing: border-box;
  padding: 9px 12px;
  border: 1px solid var(--ot-border-strong);
  border-radius: 11px;
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  line-height: var(--ot-lh-base);
  color: var(--ot-text);
  resize: vertical;
}

.cm__input:focus {
  outline: none;
  border-color: #7c3aed;
  box-shadow: var(--ot-ring);
}

.cm__write-foot {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.cm__counter {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-faint);
  font-variant-numeric: tabular-nums;
}

.cm__counter.is-near {
  color: #b45309;
}

.cm__ro {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  padding: 9px 12px;
  border-radius: var(--ot-r-md);
  background: var(--ot-surface-3);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.cm__filters {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.cm__filter {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 30px;
  padding: 0 11px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  cursor: pointer;
}

.cm__filter.is-on {
  border-color: color-mix(in srgb, #7c3aed 45%, transparent);
  background: color-mix(in srgb, #7c3aed 10%, var(--ot-surface));
  color: #6d28d9;
}

.cm__filter-count {
  min-width: 18px;
  padding: 0 5px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font-size: var(--ot-t-2xs);
  text-align: center;
}

.cm__wait {
  display: grid;
  gap: 8px;
}

.cm__wait span {
  height: 64px;
  border-radius: var(--ot-r-md);
  background: linear-gradient(
    90deg,
    var(--ot-surface-3) 25%,
    color-mix(in srgb, var(--ot-surface-3) 55%, #fff) 37%,
    var(--ot-surface-3) 63%
  );
  background-size: 400% 100%;
  animation: ot-sweep 1.5s var(--ot-ease-in-out) infinite;
  animation-delay: calc(var(--i) * 90ms);
}

.cm__empty {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  margin: 0;
  padding: 22px 12px;
  border: 1px dashed var(--ot-border-strong);
  border-radius: var(--ot-r-md);
  font-size: var(--ot-t-sm);
  color: var(--ot-text-faint);
}

.cm__list {
  position: relative;
  display: grid;
  gap: 10px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.cm__item {
  display: flex;
  gap: 10px;
  padding: 12px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-sm);
}

.cm__item.is-resolved {
  background: var(--ot-surface-2);
  box-shadow: none;
}

.cm__item.is-resolved .cm__body {
  color: var(--ot-text-muted);
}

.cm__avatar {
  flex: none;
  display: grid;
  place-items: center;
  width: 32px;
  height: 32px;
  border-radius: 50%;
  background: linear-gradient(135deg, #a78bfa, #7c3aed);
  color: #fff;
  font-size: var(--ot-t-sm);
  font-weight: 700;
}

.cm__item.is-mine .cm__avatar {
  background: linear-gradient(135deg, #2dd4bf, #0f766e);
}

.cm__main {
  display: grid;
  gap: 5px;
  flex: 1;
  min-width: 0;
}

.cm__meta {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 10px;
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

.cm__meta strong {
  font-weight: 600;
  color: var(--ot-text);
}

.cm__state {
  padding: 0 8px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
}

.cm__state.is-open {
  background: color-mix(in srgb, var(--ot-amber) 16%, transparent);
  color: #b45309;
}

.cm__state.is-done {
  background: color-mix(in srgb, var(--ot-emerald) 14%, transparent);
  color: #047857;
}

.cm__pin {
  justify-self: start;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  max-width: 100%;
  padding: 3px 9px;
  border: none;
  border-radius: 8px;
  background: color-mix(in srgb, #7c3aed 9%, var(--ot-surface));
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #6d28d9;
  text-align: start;
  cursor: pointer;
}

.cm__pin bdi {
  overflow-wrap: anywhere;
}

.cm__pin.is-flat {
  margin: 0;
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
  cursor: default;
}

.cm__body {
  margin: 0;
  font-size: var(--ot-t-sm);
  line-height: var(--ot-lh-base);
  color: var(--ot-text);
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}

.cm__resolver {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #047857;
}

.cm__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.cm__act {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  height: 28px;
  padding: 0 10px;
  border: 1px solid var(--ot-border);
  border-radius: 8px;
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  cursor: pointer;
}

.cm__act:hover:not(:disabled) {
  border-color: color-mix(in srgb, #7c3aed 40%, transparent);
  color: #6d28d9;
}

.cm__act.is-danger:hover:not(:disabled) {
  border-color: color-mix(in srgb, #e11d48 40%, transparent);
  color: #be123c;
}

.cm__act:disabled {
  opacity: 0.55;
  cursor: progress;
}

.cm-list-enter-active,
.cm-list-leave-active {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease);
}

.cm-list-enter-from,
.cm-list-leave-to {
  opacity: 0;
  transform: translateY(6px);
}

.cm-list-move {
  transition: transform var(--ot-d-base) var(--ot-ease);
}

@media (prefers-reduced-motion: reduce) {
  .cm__wait span {
    animation: none;
  }

  .cm-list-enter-active,
  .cm-list-leave-active,
  .cm-list-move {
    transition: none;
  }
}
</style>
