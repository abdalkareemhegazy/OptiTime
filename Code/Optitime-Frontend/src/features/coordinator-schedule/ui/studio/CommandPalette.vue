<template>
  <Teleport to="body">
    <transition name="cp-fade">
      <div v-if="open" class="cp-scrim" @click.self="$emit('close')">
        <div class="cp" role="dialog" aria-modal="true" :aria-label="t(`${KEY}.palette.label`)">
          <label class="cp__search">
            <i class="bi bi-command" aria-hidden="true"></i>
            <input
              ref="inputEl"
              v-model="query"
              type="search"
              :placeholder="t(`${KEY}.palette.placeholder`)"
              :aria-activedescendant="active ? `cp-${active.key}` : undefined"
              @keydown.down.prevent="move(1)"
              @keydown.up.prevent="move(-1)"
              @keydown.enter.prevent="choose(active)"
              @keydown.esc.prevent="$emit('close')"
            />
            <kbd>Esc</kbd>
          </label>

          <div class="cp__results" role="listbox">
            <template v-for="group in grouped" :key="group.name">
              <p class="cp__group">{{ t(`${KEY}.palette.groups.${group.name}`) }}</p>
              <button
                v-for="item in group.items"
                :id="`cp-${item.key}`"
                :key="item.key"
                type="button"
                role="option"
                class="cp__item"
                :class="{ 'is-active': active?.key === item.key }"
                :aria-selected="active?.key === item.key ? 'true' : 'false'"
                @mousemove="activeKey = item.key"
                @click="choose(item)"
              >
                <i :class="item.icon" aria-hidden="true"></i>
                <span class="cp__label">{{ item.label }}</span>
                <small v-if="item.hint" class="cp__hint">{{ item.hint }}</small>
              </button>
            </template>
            <p v-if="!flat.length" class="cp__none">{{ t(`${KEY}.palette.none`) }}</p>
          </div>

          <footer class="cp__foot">
            <span><kbd>↑</kbd><kbd>↓</kbd> {{ t(`${KEY}.palette.move`) }}</span>
            <span><kbd>Enter</kbd> {{ t(`${KEY}.palette.pick`) }}</span>
          </footer>
        </div>
      </div>
    </transition>
  </Teleport>
</template>

<script setup>
/**
 * One box for everything in the studio: find a lecture, a teacher, a room or
 * a cohort and go to it, or run an action (generate, fix the week, print,
 * export, switch the reading) — by keyboard, without hunting for a button.
 */
import { computed, nextTick, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

const KEY = 'pages.timetableStudio'
const ORDER = ['actions', 'cohorts', 'teachers', 'rooms', 'lectures']
const LIMIT = 8

const props = defineProps({
  open: { type: Boolean, default: false },
  /** [{ key, group, icon, label, hint?, keywords? }] */
  items: { type: Array, default: () => [] },
})

const emit = defineEmits(['pick', 'close'])

const { t } = useI18n()
const query = ref('')
const activeKey = ref('')
const inputEl = ref(null)

watch(
  () => props.open,
  async (isOpen) => {
    if (!isOpen) return
    query.value = ''
    activeKey.value = ''
    await nextTick()
    inputEl.value?.focus()
  },
)

const grouped = computed(() => {
  const needle = query.value.trim().toLowerCase()
  const words = needle.split(/\s+/).filter(Boolean)
  const matches = (item) => {
    const text = `${item.label} ${item.hint || ''} ${item.keywords || ''}`.toLowerCase()
    return words.every((word) => text.includes(word))
  }
  return ORDER.map((name) => ({
    name,
    items: props.items
      .filter((item) => item.group === name && (!words.length || matches(item)))
      .slice(0, needle ? LIMIT : name === 'actions' ? 12 : 4),
  })).filter((group) => group.items.length)
})

const flat = computed(() => grouped.value.flatMap((group) => group.items))
const active = computed(
  () => flat.value.find((item) => item.key === activeKey.value) ?? flat.value[0] ?? null,
)

function move(step) {
  if (!flat.value.length) return
  const at = Math.max(
    0,
    flat.value.findIndex((item) => item.key === active.value?.key),
  )
  const next = (at + step + flat.value.length) % flat.value.length
  activeKey.value = flat.value[next].key
  document.getElementById(`cp-${activeKey.value}`)?.scrollIntoView({ block: 'nearest' })
}

function choose(item) {
  if (!item) return
  emit('pick', item)
  emit('close')
}
</script>

<style scoped>
.cp-scrim {
  position: fixed;
  inset: 0;
  z-index: 120;
  display: grid;
  justify-items: center;
  align-items: start;
  padding: 10vh 16px 16px;
  background: rgba(12, 14, 38, 0.42);
  backdrop-filter: blur(3px);
}

.cp {
  display: flex;
  flex-direction: column;
  width: min(640px, 100%);
  max-height: 70vh;
  overflow: hidden;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-xl);
}

.cp__search {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 14px 16px;
  border-bottom: 1px solid var(--ot-border);
  color: var(--ot-brand-500);
}

.cp__search input {
  flex: 1;
  min-width: 0;
  border: 0;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-base);
  color: var(--ot-text);
  outline: none;
}

kbd {
  padding: 1px 6px;
  border: 1px solid var(--ot-border);
  border-radius: 6px;
  background: var(--ot-surface-2, #f7f8fd);
  font: inherit;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.cp__results {
  flex: 1 1 auto;
  min-height: 0;
  padding: 8px;
  overflow: auto;
}

.cp__group {
  margin: 8px 8px 4px;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-faint);
}

.cp__item {
  display: flex;
  align-items: center;
  gap: 10px;
  width: 100%;
  min-height: 40px;
  padding: 0 12px;
  border: 0;
  border-radius: 12px;
  background: transparent;
  font: inherit;
  color: var(--ot-text);
  text-align: start;
  cursor: pointer;
}

.cp__item i {
  width: 18px;
  color: var(--ot-text-muted);
}

.cp__item.is-active {
  background: var(--ot-brand-50);
}

.cp__item.is-active i {
  color: var(--ot-brand-600, #5a43f0);
}

.cp__label {
  flex: 1;
  min-width: 0;
  overflow: hidden;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.cp__hint {
  flex: none;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.cp__none {
  margin: 0;
  padding: 26px 10px;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
  text-align: center;
}

.cp__foot {
  display: flex;
  gap: 14px;
  padding: 8px 14px;
  border-top: 1px solid var(--ot-border);
  font-size: var(--ot-t-2xs);
  color: var(--ot-text-muted);
}

.cp-fade-enter-active,
.cp-fade-leave-active {
  transition: opacity var(--ot-d-fast) var(--ot-ease);
}

.cp-fade-enter-from,
.cp-fade-leave-to {
  opacity: 0;
}

@media (max-width: 640px) {
  .cp-scrim {
    padding-top: 6vh;
  }

  .cp__hint {
    display: none;
  }
}
</style>
