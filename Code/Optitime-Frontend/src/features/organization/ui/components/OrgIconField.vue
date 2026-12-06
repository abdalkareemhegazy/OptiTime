<template>
  <div class="icf">
    <div
      class="icf__drop"
      :class="{ 'is-dragging': dragging, 'is-disabled': disabled }"
      role="button"
      tabindex="0"
      :aria-label="t(`${KEY}.icon`)"
      @click="pick"
      @keydown.enter.prevent="pick"
      @keydown.space.prevent="pick"
      @dragover.prevent="dragging = !disabled"
      @dragleave="dragging = false"
      @drop.prevent="onDrop"
    >
      <OrgEmblem :color="color" :icon="modelValue" :initials="initials" size="lg" />

      <div class="icf__text">
        <span class="icf__title">{{
          modelValue ? t(`${KEY}.iconReplace`) : t(`${KEY}.iconAdd`)
        }}</span>
        <span class="icf__hint">{{ t(`${KEY}.iconHint`) }}</span>
      </div>

      <span v-if="busy" class="icf__spin" aria-hidden="true"></span>
      <button
        v-else-if="modelValue && !disabled"
        type="button"
        class="icf__clear"
        :aria-label="t(`${KEY}.iconClear`)"
        :title="t(`${KEY}.iconClear`)"
        @click.stop="clear"
      >
        <i class="bi bi-x-lg" aria-hidden="true"></i>
      </button>

      <input
        ref="inputEl"
        class="icf__input"
        type="file"
        :accept="ACCEPT.join(',')"
        :disabled="disabled"
        tabindex="-1"
        @change="onChange"
      />
    </div>

    <p v-if="error" class="icf__error">
      <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
      {{ error }}
    </p>
  </div>
</template>

<script setup>
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import OrgEmblem from '@/features/organization/ui/components/OrgEmblem.vue'

const KEY = 'pages.organization.editor.fields'

const ACCEPT = ['image/png', 'image/svg+xml', 'image/jpeg', 'image/webp']
// The icon travels inside the row, and the column holds about 64KB.
const MAX_CHARS = 60000
const MAX_FILE_BYTES = 5 * 1024 * 1024
const TILE = 128

const props = defineProps({
  modelValue: { type: String, default: '' },
  color: { type: String, required: true },
  initials: { type: String, default: '' },
  disabled: { type: Boolean, default: false },
})

const emit = defineEmits(['update:modelValue'])

const { t } = useI18n()
const inputEl = ref(null)
const dragging = ref(false)
const busy = ref(false)
const error = ref('')

function pick() {
  if (!props.disabled) inputEl.value?.click()
}

function clear() {
  error.value = ''
  emit('update:modelValue', '')
}

function onChange(event) {
  const file = event.target.files?.[0]
  event.target.value = ''
  if (file) accept(file)
}

function onDrop(event) {
  dragging.value = false
  const file = event.dataTransfer?.files?.[0]
  if (file && !props.disabled) accept(file)
}

function readDataUrl(file) {
  return new Promise((resolve, reject) => {
    const reader = new FileReader()
    reader.onload = () => resolve(String(reader.result || ''))
    reader.onerror = () => reject(reader.error)
    reader.readAsDataURL(file)
  })
}

/** Redraws a picture at tile size, which is what keeps it small enough to store. */
function shrink(dataUrl) {
  return new Promise((resolve, reject) => {
    const image = new Image()
    image.onload = () => {
      const scale = Math.min(TILE / image.width, TILE / image.height, 1)
      const canvas = document.createElement('canvas')
      canvas.width = Math.max(1, Math.round(image.width * scale))
      canvas.height = Math.max(1, Math.round(image.height * scale))
      const context = canvas.getContext('2d')
      context.drawImage(image, 0, 0, canvas.width, canvas.height)
      resolve(canvas.toDataURL('image/png'))
    }
    image.onerror = () => reject(new Error('decode failed'))
    image.src = dataUrl
  })
}

async function accept(file) {
  error.value = ''
  if (!ACCEPT.includes(file.type)) {
    error.value = t(`${KEY}.iconType`)
    return
  }
  if (file.size > MAX_FILE_BYTES) {
    error.value = t(`${KEY}.iconTooLarge`)
    return
  }

  busy.value = true
  try {
    const original = await readDataUrl(file)
    // Vector icons keep their own data; pictures are redrawn small.
    const stored = file.type === 'image/svg+xml' ? original : await shrink(original)
    if (stored.length > MAX_CHARS) {
      error.value = t(`${KEY}.iconTooLarge`)
      return
    }
    emit('update:modelValue', stored)
  } catch {
    error.value = t(`${KEY}.iconFailed`)
  } finally {
    busy.value = false
  }
}
</script>

<style scoped>
.icf {
  display: grid;
  gap: 7px;
}

.icf__drop {
  position: relative;
  display: flex;
  align-items: center;
  gap: 16px;
  padding: 14px 16px;
  border-radius: var(--ot-r-md);
  border: 1.5px dashed var(--ot-border-strong);
  background: var(--ot-surface);
  cursor: pointer;
  transition:
    border-color var(--ot-d-base) var(--ot-ease),
    background var(--ot-d-base) var(--ot-ease);
}

.icf__drop:hover:not(.is-disabled),
.icf__drop.is-dragging {
  border-color: var(--tone, var(--ot-brand-400));
  background: color-mix(in srgb, var(--ot-brand-500) 4%, var(--ot-surface));
}

.icf__drop:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.icf__drop.is-disabled {
  cursor: not-allowed;
  opacity: 0.7;
}

.icf__text {
  display: grid;
  gap: 3px;
  min-width: 0;
}

.icf__title {
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text);
}

.icf__hint {
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-snug);
  color: var(--ot-text-faint);
}

.icf__clear {
  display: grid;
  place-items: center;
  width: 30px;
  height: 30px;
  margin-inline-start: auto;
  border: none;
  border-radius: 9px;
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.icf__clear:hover {
  background: color-mix(in srgb, var(--ot-danger) 12%, transparent);
  color: #be123c;
}

.icf__spin {
  width: 18px;
  height: 18px;
  margin-inline-start: auto;
  border-radius: 50%;
  border: 2px solid var(--ot-border-strong);
  border-top-color: var(--ot-brand-500);
  animation: icf-spin 620ms linear infinite;
}

@keyframes icf-spin {
  to {
    transform: rotate(360deg);
  }
}

.icf__input {
  position: absolute;
  width: 1px;
  height: 1px;
  opacity: 0;
  pointer-events: none;
}

.icf__error {
  display: flex;
  align-items: center;
  gap: 7px;
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: #be123c;
}
</style>
