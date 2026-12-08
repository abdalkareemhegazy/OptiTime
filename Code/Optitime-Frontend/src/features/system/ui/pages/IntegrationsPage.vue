<template>
  <AppShell :page-title="t('routes.integrations')">
    <div class="ip">
      <SystemHero
        icon="bi bi-plug"
        :stats="heroStats"
        :subtitle="t(`${KEY}.subtitle`)"
        :title="t(`${KEY}.title`)"
        tone="amber"
      >
        <template #actions>
          <AppActionButton
            icon="bi bi-arrow-clockwise"
            :loading="loading"
            variant="ghost"
            @click="load"
          >
            {{ t(`${KEY}.refresh`) }}
          </AppActionButton>
        </template>
      </SystemHero>

      <section v-if="!can" class="notice" role="status">
        <i class="bi bi-lock" aria-hidden="true"></i>{{ t(`${KEY}.forbidden`) }}
      </section>

      <template v-else>
        <p v-if="loadError" class="notice is-bad" role="alert">
          <i class="bi bi-plug" aria-hidden="true"></i>{{ loadError }}
        </p>

        <!-- The key just made: the only time anybody sees it -->
        <transition name="reveal">
          <section v-if="freshSecret" class="panel secret" role="alert">
            <div class="secret__head">
              <h2 class="panel__title">
                <i class="bi bi-key" aria-hidden="true"></i>
                {{ t(`${KEY}.keys.onceTitle`, { name: freshSecret.name }) }}
              </h2>
              <p class="panel__lead">{{ t(`${KEY}.keys.onceText`) }}</p>
            </div>
            <code class="secret__value" dir="ltr">{{ freshSecret.secret }}</code>
            <div class="secret__actions">
              <AppActionButton icon="bi bi-clipboard" variant="primary" @click="copySecret">
                {{ copied ? t(`${KEY}.keys.copied`) : t(`${KEY}.keys.copy`) }}
              </AppActionButton>
              <AppActionButton variant="quiet" @click="freshSecret = null">
                {{ t(`${KEY}.keys.dismiss`) }}
              </AppActionButton>
            </div>
          </section>
        </transition>

        <!-- Keys others call in with -->
        <section class="panel">
          <header class="panel__head">
            <h2 class="panel__title">{{ t(`${KEY}.keys.title`) }}</h2>
            <p class="panel__lead">{{ t(`${KEY}.keys.lead`) }}</p>
          </header>

          <form class="keyform" @submit.prevent="submitKey">
            <label class="keyform__field">
              <span class="ip__label">{{ t(`${KEY}.keys.name`) }}</span>
              <input
                v-model="form.name"
                class="ip__input"
                maxlength="100"
                :placeholder="t(`${KEY}.keys.namePlaceholder`)"
                type="text"
              />
            </label>

            <div class="keyform__field">
              <span class="ip__label">{{ t(`${KEY}.keys.scopes`) }}</span>
              <div class="chips" role="group" :aria-label="t(`${KEY}.keys.scopes`)">
                <button
                  v-for="scope in scopes"
                  :key="scope"
                  type="button"
                  class="chip"
                  :class="{ 'is-on': form.scopes.includes(scope) }"
                  :aria-pressed="form.scopes.includes(scope) ? 'true' : 'false'"
                  @click="toggleScope(scope)"
                >
                  {{ scopeLabel(scope) }}
                </button>
              </div>
            </div>

            <label class="keyform__field">
              <span class="ip__label">{{ t(`${KEY}.keys.expires`) }}</span>
              <input v-model="form.expiresAt" class="ip__input" type="date" />
            </label>

            <label class="keyform__field">
              <span class="ip__label">{{ t(`${KEY}.keys.addresses`) }}</span>
              <input
                v-model="addressText"
                class="ip__input"
                dir="ltr"
                :placeholder="t(`${KEY}.keys.addressesPlaceholder`)"
                type="text"
              />
            </label>

            <AppActionButton
              icon="bi bi-plus-lg"
              :disabled="!canSubmitKey"
              :loading="working === 'create'"
              type="submit"
              variant="primary"
            >
              {{ t(`${KEY}.keys.make`) }}
            </AppActionButton>
          </form>

          <p v-if="!keys.length" class="empty">
            <i class="bi bi-key" aria-hidden="true"></i>{{ t(`${KEY}.keys.empty`) }}
          </p>

          <ul v-else class="keys">
            <li v-for="key in keys" :key="key.id" class="key" :class="{ 'is-off': !key.is_usable }">
              <div class="key__id">
                <b class="key__name">{{ key.name }}</b>
                <code class="key__prefix" dir="ltr">{{ key.key_prefix }}…</code>
              </div>
              <div class="key__scopes">
                <span v-for="scope in key.scopes" :key="scope" class="tag">
                  {{ scopeLabel(scope) }}
                </span>
              </div>
              <div class="key__facts">
                <span>
                  <i class="bi bi-clock-history" aria-hidden="true"></i>
                  {{
                    key.last_used_at
                      ? t(`${KEY}.keys.lastUsed`, { when: when(key.last_used_at) })
                      : t(`${KEY}.keys.neverUsed`)
                  }}
                </span>
                <span v-if="key.expires_at">
                  <i class="bi bi-calendar-x" aria-hidden="true"></i>
                  {{ t(`${KEY}.keys.expiresOn`, { when: when(key.expires_at) }) }}
                </span>
                <span v-if="key.revoked_at" class="is-bad">
                  <i class="bi bi-slash-circle" aria-hidden="true"></i>
                  {{ t(`${KEY}.keys.revokedOn`, { when: when(key.revoked_at) }) }}
                </span>
              </div>
              <AppActionButton
                v-if="key.is_usable"
                icon="bi bi-slash-circle"
                :loading="working === key.id"
                variant="danger"
                @click="revokeKey(key.id)"
              >
                {{ t(`${KEY}.keys.revoke`) }}
              </AppActionButton>
            </li>
          </ul>
        </section>

        <!-- Systems this one calls out to -->
        <section v-for="row in integrations" :key="row.key" class="panel">
          <header class="panel__head">
            <h2 class="panel__title">
              <i :class="INTEGRATION_ICONS[row.key] || 'bi bi-plug'" aria-hidden="true"></i>
              {{ t(`${KEY}.kinds.${row.key}.title`) }}
            </h2>
            <p class="panel__lead">{{ t(`${KEY}.kinds.${row.key}.lead`) }}</p>
          </header>

          <div class="conf">
            <label class="conf__field">
              <span class="ip__label">{{ t(`${KEY}.driver`) }}</span>
              <select v-model="drafts[row.key].driver" class="ip__input">
                <option v-for="driver in row.drivers" :key="driver" :value="driver">
                  {{ t(`${KEY}.drivers.${driver}`) }}
                </option>
              </select>
            </label>

            <label
              v-for="(shape, field) in row.fields"
              :key="field"
              class="conf__field"
              :class="{ 'is-missing': missing[row.key]?.includes(field) }"
            >
              <span class="ip__label">
                {{ t(`${KEY}.fields.${field}`) }}
                <em v-if="shape.required">*</em>
              </span>
              <input
                v-model="drafts[row.key].config[field]"
                class="ip__input"
                dir="ltr"
                :placeholder="
                  shape.secret && row.config[field]?.is_set ? t(`${KEY}.secretKept`) : ''
                "
                :type="shape.secret ? 'password' : 'text'"
              />
            </label>

            <label class="conf__switch">
              <input v-model="drafts[row.key].is_enabled" type="checkbox" />
              <span>{{ t(`${KEY}.enabled`) }}</span>
            </label>
          </div>

          <p v-if="row.last_test_result" class="result" :class="`is-${row.last_test_result}`">
            <i
              :class="
                row.last_test_result === 'ok'
                  ? 'bi bi-check-circle-fill'
                  : row.last_test_result === 'failed'
                    ? 'bi bi-x-octagon-fill'
                    : 'bi bi-question-circle-fill'
              "
              aria-hidden="true"
            ></i>
            <span>
              <b>{{ t(`${KEY}.results.${row.last_test_result}`) }}</b>
              <span class="result__said">{{ row.last_test_message }}</span>
              <small v-if="row.last_tested_at">{{ when(row.last_tested_at) }}</small>
            </span>
          </p>

          <div class="conf__actions">
            <AppActionButton
              icon="bi bi-plug"
              :loading="working === row.key"
              variant="ghost"
              @click="runTest(row.key)"
            >
              {{ t(`${KEY}.test.action`) }}
            </AppActionButton>
            <AppActionButton
              icon="bi bi-check2"
              :loading="working === row.key"
              variant="primary"
              @click="persist(row)"
            >
              {{ t(`${KEY}.save`) }}
            </AppActionButton>
          </div>
        </section>
      </template>
    </div>
  </AppShell>
</template>

<script setup>
/**
 * The systems outside this one: the keys they call in with, and the servers
 * this one calls out to.
 *
 * A secret is shown once or never. A new key's text is held on screen until
 * it is dismissed, because there is no second chance to see it; an
 * integration's password is never sent back at all, so an untouched field
 * leaves what is stored alone.
 */
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppActionButton from '@/components/common/AppActionButton.vue'
import AppShell from '@/components/layout/AppShell.vue'
import { useIntegrationsPage } from '@/features/system/model/composables/useIntegrationsPage'
import SystemHero from '@/features/system/ui/components/SystemHero.vue'

const KEY = 'system.integrations'

const INTEGRATION_ICONS = {
  mail: 'bi bi-envelope-at',
  sms: 'bi bi-chat-dots',
  biometric: 'bi bi-fingerprint',
}

const { t, locale } = useI18n()

const {
  can,
  keys,
  scopes,
  integrations,
  loading,
  loadError,
  working,
  freshSecret,
  load,
  createKey,
  revokeKey,
  saveIntegration,
  testIntegration,
} = useIntegrationsPage()

const form = reactive({ name: '', scopes: [], expiresAt: '', allowedIps: [] })
const addressText = ref('')
const copied = ref(false)

/** One draft per integration, so typing in one does not touch another. */
const drafts = reactive({})
const missing = reactive({})

watch(
  integrations,
  (rows) => {
    for (const row of rows) {
      const config = {}
      for (const [field, shape] of Object.entries(row.fields ?? {})) {
        // A secret starts empty: what is stored is never sent here, and an
        // empty field means "leave it as it is".
        config[field] = shape.secret ? '' : (row.config?.[field] ?? '')
      }
      drafts[row.key] = { driver: row.driver, is_enabled: row.is_enabled, config }
    }
  },
  { immediate: true },
)

const heroStats = computed(() => [
  {
    key: 'keys',
    icon: 'bi bi-key',
    label: t(`${KEY}.stats.keys`),
    value: keys.value.filter((key) => key.is_usable).length,
  },
  {
    key: 'connected',
    icon: 'bi bi-plug',
    label: t(`${KEY}.stats.connected`),
    value: integrations.value.filter((row) => row.is_enabled).length,
  },
  {
    key: 'failing',
    icon: 'bi bi-exclamation-triangle',
    label: t(`${KEY}.stats.failing`),
    value: integrations.value.filter((row) => row.last_test_result === 'failed').length,
    tone: integrations.value.some((row) => row.last_test_result === 'failed') ? 'bad' : undefined,
  },
])

const canSubmitKey = computed(() => form.name.trim().length > 0 && form.scopes.length > 0)

/**
 * A scope is named "attendance.push", and vue-i18n reads a dot as a step down
 * the message tree — so the label is kept under a name without one.
 */
function scopeLabel(scope) {
  const name = `${scope}`.replace(/\.(\w)/g, (_, letter) => letter.toUpperCase())
  return t(`${KEY}.scopes.${name}`)
}

function toggleScope(scope) {
  const at = form.scopes.indexOf(scope)
  if (at >= 0) form.scopes.splice(at, 1)
  else form.scopes.push(scope)
}

async function submitKey() {
  if (!canSubmitKey.value) return
  form.allowedIps = addressText.value
    .split(/[,\s]+/)
    .map((one) => one.trim())
    .filter(Boolean)
  if (await createKey(form)) {
    form.name = ''
    form.scopes = []
    form.expiresAt = ''
    addressText.value = ''
  }
}

async function copySecret() {
  try {
    await navigator.clipboard.writeText(freshSecret.value?.secret ?? '')
    copied.value = true
    window.setTimeout(() => (copied.value = false), 2000)
  } catch {
    // Some browsers refuse without a gesture they recognise; the key is on
    // screen either way, which is what matters.
    copied.value = false
  }
}

async function persist(row) {
  const draft = drafts[row.key]
  // Only what was typed goes back: an empty secret means "keep the stored one".
  const config = {}
  for (const [field, shape] of Object.entries(row.fields ?? {})) {
    const value = `${draft.config[field] ?? ''}`.trim()
    if (shape.secret && value === '') continue
    config[field] = value
  }

  missing[row.key] = Object.entries(row.fields ?? {})
    .filter(
      ([field, shape]) =>
        shape.required && !config[field] && !(shape.secret && row.config?.[field]?.is_set),
    )
    .map(([field]) => field)

  if (draft.is_enabled && missing[row.key].length) return

  await saveIntegration(row.key, { ...draft, config })
}

async function runTest(key) {
  const answer = await testIntegration(key)
  if (!answer) return
  const row = integrations.value.find((one) => one.key === key)
  if (row && !row.last_test_result) {
    // The server refused before it ran; show its answer where the rest go.
    row.last_test_result = answer.result
    row.last_test_message = answer.message
  }
}

function when(value) {
  if (!value) return ''
  return new Date(value).toLocaleString(locale.value === 'ar' ? 'ar' : 'en-GB', {
    dateStyle: 'medium',
    timeStyle: 'short',
  })
}

onMounted(load)
</script>

<style scoped>
.ip {
  display: grid;
  gap: var(--ot-s-5, 20px);
}

.panel {
  display: grid;
  gap: 14px;
  padding: var(--ot-s-6, 24px);
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-lg, 22px);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-sm);
}

.panel__head {
  display: grid;
  gap: 4px;
}

.panel__title {
  display: flex;
  align-items: center;
  gap: 9px;
  margin: 0;
  font-size: var(--ot-t-lg);
  font-weight: 800;
  color: var(--ot-text);
}

.panel__lead {
  margin: 0;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

.ip__label {
  display: block;
  margin-block-end: 4px;
  font-size: 0.68rem;
  font-weight: 700;
  color: var(--ot-text-faint);
}

.ip__label em {
  color: var(--ot-danger, #b91c1c);
  font-style: normal;
}

.ip__input {
  inline-size: 100%;
  padding: 9px 11px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-sm, 12px);
  background: var(--ot-surface-2);
  color: var(--ot-text);
  font: inherit;
  font-size: var(--ot-t-sm);
}

.ip__input:focus {
  outline: 2px solid var(--ot-brand-300);
  outline-offset: 1px;
}

/* ---- The key shown once ------------------------------------------------------- */

.secret {
  border-color: var(--ot-brand-300);
  background: linear-gradient(
    180deg,
    color-mix(in srgb, var(--ot-brand-500) 7%, var(--ot-surface)),
    var(--ot-surface)
  );
}

.secret__value {
  display: block;
  padding: 12px 14px;
  border: 1px dashed var(--ot-brand-300);
  border-radius: var(--ot-r-sm, 12px);
  background: var(--ot-surface);
  color: var(--ot-brand-700);
  font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
  font-size: 0.92rem;
  word-break: break-all;
  user-select: all;
}

.secret__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.reveal-enter-active {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-slow) var(--ot-ease-spring);
}

.reveal-enter-from {
  opacity: 0;
  transform: translateY(-8px);
}

/* ---- Making a key ------------------------------------------------------------- */

.keyform {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
  align-items: end;
  gap: 12px;
  padding: 14px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-md, 16px);
  background: var(--ot-surface-2);
}

.chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.chip {
  padding: 6px 11px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  color: var(--ot-text-muted);
  font: inherit;
  font-size: 0.72rem;
  font-weight: 700;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.chip.is-on {
  border-color: var(--ot-brand-300);
  background: var(--ot-brand-50);
  color: var(--ot-brand-700);
}

/* ---- The keys that exist ------------------------------------------------------- */

.keys {
  display: grid;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.key {
  display: grid;
  grid-template-columns: minmax(150px, 1fr) minmax(120px, auto) minmax(180px, 1.2fr) auto;
  align-items: center;
  gap: 12px;
  padding: 12px 14px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-md, 16px);
  background: var(--ot-surface-2);
}

.key.is-off {
  opacity: 0.6;
}

@media (max-width: 860px) {
  .key {
    grid-template-columns: minmax(0, 1fr);
  }
}

.key__id {
  display: grid;
  gap: 2px;
  min-inline-size: 0;
}

.key__name {
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
}

.key__prefix {
  font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
  font-size: 0.7rem;
  color: var(--ot-text-faint);
}

.key__scopes,
.key__facts {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  font-size: 0.7rem;
  color: var(--ot-text-muted);
}

.key__facts span {
  display: inline-flex;
  align-items: center;
  gap: 5px;
}

.key__facts .is-bad {
  color: var(--ot-danger, #b91c1c);
}

.tag {
  padding: 2px 8px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font-size: 0.68rem;
  font-weight: 700;
}

/* ---- One integration ----------------------------------------------------------- */

.conf {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
  gap: 12px;
  align-items: end;
}

.conf__field.is-missing .ip__input {
  border-color: var(--ot-danger, #b91c1c);
}

.conf__switch {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
  cursor: pointer;
}

.conf__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.result {
  display: flex;
  align-items: flex-start;
  gap: 9px;
  margin: 0;
  padding: 11px 13px;
  border-radius: var(--ot-r-md, 16px);
  background: var(--ot-surface-2);
  font-size: var(--ot-t-sm);
}

.result span {
  display: grid;
  gap: 2px;
  min-inline-size: 0;
}

.result__said {
  color: var(--ot-text-muted);
  overflow-wrap: anywhere;
}

.result small {
  color: var(--ot-text-faint);
  font-size: 0.68rem;
}

.result.is-ok {
  background: color-mix(in srgb, var(--ot-emerald, #059669) 10%, var(--ot-surface));
  color: var(--ot-emerald, #059669);
}

.result.is-failed {
  background: color-mix(in srgb, var(--ot-danger, #b91c1c) 10%, var(--ot-surface));
  color: var(--ot-danger, #b91c1c);
}

.notice,
.empty {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  margin: 0;
  padding: 1.1rem;
  border: 1px dashed var(--ot-border);
  border-radius: var(--ot-r-md, 16px);
  color: var(--ot-text-muted);
  font-size: var(--ot-t-sm);
  text-align: center;
}

.notice.is-bad {
  border-style: solid;
  border-color: color-mix(in srgb, var(--ot-danger, #b91c1c) 35%, var(--ot-border));
  color: var(--ot-danger, #b91c1c);
}

@media (prefers-reduced-motion: reduce) {
  .chip,
  .reveal-enter-active {
    transition: none;
  }
}
</style>
