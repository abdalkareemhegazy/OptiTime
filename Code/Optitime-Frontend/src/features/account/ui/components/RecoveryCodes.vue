<template>
  <div class="rc">
    <ol class="rc__grid" dir="ltr">
      <li v-for="(code, index) in codes" :key="code" class="rc__code" :style="{ '--i': index }">
        <span class="rc__n">{{ index + 1 }}</span>
        <code>{{ code }}</code>
      </li>
    </ol>
    <div class="rc__actions">
      <button type="button" class="rc__btn" @click="copyAll">
        <i :class="copied ? 'bi bi-clipboard-check' : 'bi bi-clipboard'" aria-hidden="true"></i>
        {{ copied ? t('account.twoFactor.copied') : t('account.twoFactor.copyAll') }}
      </button>
      <button type="button" class="rc__btn" @click="download">
        <i class="bi bi-download" aria-hidden="true"></i>
        {{ t('account.twoFactor.download') }}
      </button>
    </div>
  </div>
</template>

<script setup>
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps({
  codes: { type: Array, required: true },
  email: { type: String, default: '' },
})

const { t } = useI18n()
const copied = ref(false)

function asText() {
  return [
    t('account.twoFactor.fileTitle'),
    props.email ? t('account.twoFactor.fileAccount', { email: props.email }) : '',
    new Date().toISOString().slice(0, 10),
    '',
    ...props.codes,
  ]
    .filter((line, index) => line !== '' || index === 3)
    .join('\n')
}

async function copyAll() {
  try {
    await navigator.clipboard.writeText(asText())
    copied.value = true
    window.setTimeout(() => (copied.value = false), 2000)
  } catch {
    copied.value = false
  }
}

function download() {
  const blob = new Blob([asText() + '\n'], { type: 'text/plain;charset=utf-8' })
  const url = URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = url
  link.download = 'optitime-recovery-codes.txt'
  document.body.appendChild(link)
  link.click()
  link.remove()
  URL.revokeObjectURL(url)
}
</script>

<style scoped>
.rc {
  display: grid;
  gap: var(--ot-s-3);
}

.rc__grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 8px;
  margin: 0;
  padding: var(--ot-s-3);
  list-style: none;
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, var(--ot-surface-2) 70%, transparent);
  border: 1px dashed var(--ot-border-strong);
}

.rc__code {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 7px 10px;
  border-radius: var(--ot-r-sm);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-sm);
  animation: rc-in 420ms var(--ot-ease-out) both calc(var(--i) * 45ms);
}

.rc__code code {
  font-family: ui-monospace, 'SFMono-Regular', Consolas, monospace;
  font-size: 13px;
  font-weight: 700;
  letter-spacing: 0.06em;
  color: var(--ot-text);
}

.rc__n {
  width: 18px;
  font-size: 10px;
  font-weight: 700;
  color: var(--ot-text-faint);
}

.rc__actions {
  display: flex;
  gap: var(--ot-s-2);
}

.rc__btn {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 7px 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  color: var(--ot-text-muted);
  font-size: var(--ot-t-xs);
  font-weight: 700;
  cursor: pointer;
  transition:
    border-color var(--ot-d-base) var(--ot-ease),
    color var(--ot-d-base) var(--ot-ease);
}

.rc__btn:hover {
  border-color: var(--ot-brand-500);
  color: var(--ot-brand-500);
}

@keyframes rc-in {
  from {
    opacity: 0;
    transform: translateY(6px);
  }
}

@media (prefers-reduced-motion: reduce) {
  .rc__code {
    animation: none;
  }
}
</style>
