<template>
  <transition name="imp">
    <div v-if="authStore.isImpersonating" class="imp" role="status">
      <span class="imp__stripes" aria-hidden="true"></span>
      <span class="imp__icon" aria-hidden="true"><i class="bi bi-incognito"></i></span>
      <span class="imp__text">
        <strong>{{ t('account.impersonation.banner', { name: displayName }) }}</strong>
        <small>{{ t('account.impersonation.by', { name: impersonatorName }) }}</small>
      </span>
      <button type="button" class="imp__stop" :disabled="stopping" @click="stop">
        <i class="bi bi-box-arrow-in-left" aria-hidden="true"></i>
        {{ stopping ? t('account.impersonation.stopping') : t('account.impersonation.stop') }}
      </button>
    </div>
  </transition>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { useToast } from 'vue-toastification'
import { describeApiError } from '@/lib/apiErrors'
import { useAuthStore } from '@/store/auth.store'

/**
 * Stays at the top of every screen while an administrator is signed in as
 * somebody else, so it is never forgotten, and takes them back in one click.
 */
const { t, locale } = useI18n()
const router = useRouter()
const toast = useToast()
const authStore = useAuthStore()
const stopping = ref(false)

function nameOf(person) {
  if (!person) return ''
  return locale.value === 'en' ? person.name_en || person.name : person.name || person.name_en
}

const displayName = computed(() => nameOf(authStore.user))
const impersonatorName = computed(() => nameOf(authStore.impersonator))

async function stop() {
  stopping.value = true
  try {
    const restored = await authStore.stopImpersonation()
    if (!restored) {
      await router.replace({ name: 'login' })
      return
    }
    toast.success(t('account.impersonation.stopped'))
    await router.replace({ name: 'users-management' })
  } catch (error) {
    toast.error(describeApiError(error))
  } finally {
    stopping.value = false
  }
}
</script>

<style scoped>
.imp {
  position: relative;
  z-index: 45;
  display: flex;
  align-items: center;
  gap: var(--ot-s-3);
  flex-shrink: 0;
  padding: 8px clamp(12px, 1.6vw, 22px);
  overflow: hidden;
  background: linear-gradient(
    90deg,
    color-mix(in srgb, var(--ot-warning) 88%, #7c2d12),
    color-mix(in srgb, var(--ot-pink) 70%, var(--ot-warning))
  );
  color: #2b1300;
}

.imp__stripes {
  position: absolute;
  inset: 0;
  background: repeating-linear-gradient(
    -45deg,
    rgba(255, 255, 255, 0.14) 0 14px,
    transparent 14px 28px
  );
  animation: imp-slide 1.6s linear infinite;
  pointer-events: none;
}

.imp__icon {
  position: relative;
  display: grid;
  place-items: center;
  width: 30px;
  height: 30px;
  flex-shrink: 0;
  border-radius: 50%;
  background: rgba(255, 255, 255, 0.35);
  font-size: 16px;
}

.imp__text {
  position: relative;
  display: grid;
  min-width: 0;
  flex: 1;
}

.imp__text strong {
  font-size: var(--ot-t-sm);
  font-weight: 800;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.imp__text small {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  opacity: 0.8;
}

.imp__stop {
  position: relative;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 7px 14px;
  border: none;
  border-radius: var(--ot-r-pill);
  background: #1c1033;
  color: #ffffff;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 800;
  white-space: nowrap;
  cursor: pointer;
  box-shadow: 0 6px 16px rgba(28, 16, 51, 0.35);
  transition: transform var(--ot-d-fast) var(--ot-ease-out);
}

.imp__stop:hover:not(:disabled) {
  transform: translateY(-1px);
}

.imp__stop:disabled {
  opacity: 0.7;
  cursor: progress;
}

html[dir='rtl'] .imp__stop i {
  transform: scaleX(-1);
}

.imp-enter-active,
.imp-leave-active {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-out);
}

.imp-enter-from,
.imp-leave-to {
  opacity: 0;
  transform: translateY(-100%);
}

@keyframes imp-slide {
  to {
    background-position: 40px 0;
  }
}

@media (max-width: 560px) {
  .imp__text small {
    display: none;
  }
}

@media (prefers-reduced-motion: reduce) {
  .imp__stripes {
    animation: none;
  }
}
</style>
