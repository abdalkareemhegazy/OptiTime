<template>
  <div class="codes">
    <ol class="codes__list" dir="ltr">
      <li v-for="(code, index) in codes" :key="code" :style="{ '--i': index }">
        <code>{{ code }}</code>
      </li>
    </ol>
    <div class="codes__actions">
      <AppButton
        :icon="copied ? 'bi bi-clipboard-check' : 'bi bi-clipboard'"
        size="small"
        @click="copy(asText())"
      >
        {{ t(`${KEY}.${copied ? 'copied' : 'copyAll'}`) }}
      </AppButton>
      <AppButton icon="bi bi-download" size="small" @click="download">
        {{ t(`${KEY}.download`) }}
      </AppButton>
    </div>
  </div>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import { toYmd } from '@/lib/clock'
import { useCopied } from '@/lib/copyText'
import { useAuthStore } from '@/store/auth.store'

/** The codes that open the account without its phone, to copy or to keep as a file. */
const props = defineProps({
  codes: { type: Array, required: true },
})

const KEY = 'account.twoFactor'
const { t } = useI18n()
const authStore = useAuthStore()
const { copied, copy } = useCopied()

function asText() {
  const email = authStore.user?.email
  const head = [t(`${KEY}.fileTitle`), email && t(`${KEY}.fileAccount`, { email }), toYmd()]
  return [...head.filter(Boolean), '', ...props.codes, ''].join('\n')
}

function download() {
  const url = URL.createObjectURL(new Blob([asText()], { type: 'text/plain;charset=utf-8' }))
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
.codes {
  display: grid;
  gap: var(--ot-s-3);
}

.codes__list {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--ot-s-1) var(--ot-s-6);
  margin: 0;
  padding: var(--ot-s-4) var(--ot-s-5);
  border: 1px dashed var(--ot-border-strong);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface-2);
  list-style: none;
  counter-reset: code;
}

.codes__list li {
  display: flex;
  align-items: baseline;
  gap: var(--ot-s-2);
  counter-increment: code;
  animation: ot-settle var(--ot-d-slow) var(--ot-ease-out) both;
  animation-delay: calc(var(--i) * var(--ot-stagger));
}

.codes__list li::before {
  content: counter(code);
  inline-size: 1.6em;
  font-size: var(--ot-t-2xs);
  color: var(--ot-text-faint);
  text-align: end;
}

.codes__list code {
  font: 600 var(--ot-t-sm) / 2 var(--ot-font-en);
  font-variant-numeric: tabular-nums;
  color: var(--ot-text);
}

.codes__actions {
  display: flex;
  justify-content: center;
  gap: var(--ot-s-2);
}

@media (prefers-reduced-motion: reduce) {
  .codes__list li {
    animation: none;
  }
}
</style>
