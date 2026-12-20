<template>
  <Teleport to="body">
    <transition name="drawer" @after-enter="focusFirst" @after-leave="restoreFocus">
      <div
        v-if="editor.open"
        class="ue"
        @keydown.esc.stop="editor.requestClose()"
        @keydown.tab="trapTab"
      >
        <div class="ue__scrim" aria-hidden="true" @click="editor.requestClose()"></div>

        <aside
          ref="panelEl"
          class="ue__panel"
          role="dialog"
          aria-modal="true"
          :aria-labelledby="titleId"
          :style="{ '--tone': tone }"
          tabindex="-1"
        >
          <header class="ue__head">
            <span class="ue__cover" aria-hidden="true">
              <span class="ue__orb"></span>
              <span class="ue__mesh"></span>
            </span>

            <div class="ue__head-row">
              <UserAvatar
                :active="editor.draft.is_active"
                :avatar="editor.view?.avatar"
                :color="tone"
                :initials="initials"
                size="lg"
              />
              <div class="ue__titles">
                <p class="ue__eyebrow">{{ t(`${KEY}.titles.${editor.mode}`) }}</p>
                <h2 :id="titleId" class="ue__title">{{ previewName }}</h2>
                <div class="ue__chips">
                  <span v-if="editor.draft.email" class="ue__chip" dir="ltr">{{
                    editor.draft.email
                  }}</span>
                  <span v-if="editor.isSelf" class="ue__chip ue__chip--you">
                    <i class="bi bi-person-check-fill" aria-hidden="true"></i>
                    {{ t(`${PAGE}.row.you`) }}
                  </span>
                  <span v-if="editor.view?.teaching" class="ue__chip">
                    <i class="bi bi-easel" aria-hidden="true"></i>
                    {{ t(`${PAGE}.row.teaches`, { count: editor.view.teaching }) }}
                  </span>
                  <span v-if="editor.readOnly" class="ue__chip ue__chip--view">
                    <i class="bi bi-eye" aria-hidden="true"></i>
                    {{ t(`${KEY}.viewOnly`) }}
                  </span>
                </div>
              </div>
              <button
                type="button"
                class="ue__close"
                :aria-label="t(`${KEY}.close`)"
                @click="editor.requestClose()"
              >
                <i class="bi bi-x-lg" aria-hidden="true"></i>
              </button>
            </div>
          </header>

          <div class="ue__body">
            <!-- Identity -->
            <section class="ue__section">
              <div class="ue__sec-head">
                <h3 class="ue__sec-title">{{ t(`${KEY}.sections.identity`) }}</h3>
                <p class="ue__sec-hint">{{ t(`${KEY}.sections.identityHint`) }}</p>
              </div>

              <div class="ue__grid">
                <div class="field field--full">
                  <label class="field__label" :for="`${uid}-name`">{{
                    t(`${KEY}.fields.name`)
                  }}</label>
                  <SettingsInput
                    :disabled="editor.readOnly"
                    icon="bi bi-person"
                    :input-id="`${uid}-name`"
                    :invalid="Boolean(editor.errors.name)"
                    :model-value="editor.draft.name"
                    :placeholder="t(`${KEY}.fields.namePlaceholder`)"
                    @update:model-value="editor.setField('name', $event)"
                  />
                  <p v-if="editor.errors.name" class="field__error">{{ editor.errors.name }}</p>
                </div>

                <div class="field field--full">
                  <label class="field__label" :for="`${uid}-email`">{{
                    t(`${KEY}.fields.email`)
                  }}</label>
                  <SettingsInput
                    :disabled="editor.readOnly"
                    icon="bi bi-envelope"
                    :input-id="`${uid}-email`"
                    :invalid="Boolean(editor.errors.email)"
                    :model-value="editor.draft.email"
                    placeholder="name@optitime.local"
                    type="email"
                    @update:model-value="editor.setField('email', $event)"
                  />
                  <p v-if="editor.errors.email" class="field__error">{{ editor.errors.email }}</p>
                  <p v-else class="field__hint">{{ t(`${KEY}.fields.emailHint`) }}</p>
                </div>

                <div class="field field--full">
                  <label class="field__label" :for="`${uid}-name-en`">{{
                    t(`${KEY}.fields.nameEn`)
                  }}</label>
                  <SettingsInput
                    :disabled="editor.readOnly"
                    dir="ltr"
                    icon="bi bi-translate"
                    :input-id="`${uid}-name-en`"
                    :model-value="editor.draft.name_en"
                    :placeholder="t(`${KEY}.fields.nameEnPlaceholder`)"
                    @update:model-value="editor.setField('name_en', $event)"
                  />
                  <p class="field__hint">{{ t(`${KEY}.fields.nameEnHint`) }}</p>
                </div>

                <div class="field">
                  <label class="field__label" :for="`${uid}-username`">{{
                    t(`${KEY}.fields.username`)
                  }}</label>
                  <SettingsInput
                    :disabled="editor.readOnly"
                    dir="ltr"
                    icon="bi bi-person-badge"
                    :input-id="`${uid}-username`"
                    :invalid="Boolean(editor.errors.username)"
                    :model-value="editor.draft.username"
                    placeholder="layla.h"
                    @update:model-value="editor.setField('username', $event)"
                  />
                  <p v-if="editor.errors.username" class="field__error">
                    {{ editor.errors.username }}
                  </p>
                  <p v-else class="field__hint">{{ t(`${KEY}.fields.usernameHint`) }}</p>
                </div>

                <div v-if="editor.staffAccount" class="field">
                  <label class="field__label" :for="`${uid}-employee-number`">{{
                    t(`${KEY}.fields.employeeNumber`)
                  }}</label>
                  <SettingsInput
                    :disabled="editor.readOnly"
                    dir="ltr"
                    icon="bi bi-person-vcard"
                    :input-id="`${uid}-employee-number`"
                    :invalid="Boolean(editor.errors.employee_number)"
                    :model-value="editor.draft.employee_number"
                    placeholder="EMP-000123"
                    @update:model-value="editor.setField('employee_number', $event)"
                  />
                  <p v-if="editor.errors.employee_number" class="field__error">
                    {{ editor.errors.employee_number }}
                  </p>
                  <p v-else class="field__hint">
                    {{
                      editor.mode === 'create'
                        ? t(`${KEY}.fields.employeeNumberHintNew`)
                        : t(`${KEY}.fields.employeeNumberHint`)
                    }}
                  </p>
                </div>

                <div class="field">
                  <label class="field__label" :for="`${uid}-phone`">{{
                    t(`${KEY}.fields.phone`)
                  }}</label>
                  <SettingsInput
                    :disabled="editor.readOnly"
                    dir="ltr"
                    icon="bi bi-telephone"
                    :input-id="`${uid}-phone`"
                    :invalid="Boolean(editor.errors.phone)"
                    :model-value="editor.draft.phone"
                    placeholder="+963 9xx xxx xxx"
                    type="tel"
                    @update:model-value="editor.setField('phone', $event)"
                  />
                  <p v-if="editor.errors.phone" class="field__error">{{ editor.errors.phone }}</p>
                </div>
              </div>
            </section>

            <!-- Access -->
            <section class="ue__section">
              <div class="ue__sec-head">
                <h3 class="ue__sec-title">{{ t(`${KEY}.sections.access`) }}</h3>
                <p class="ue__sec-hint">{{ t(`${KEY}.sections.accessHint`) }}</p>
              </div>

              <div class="ue__grid">
                <div v-if="editor.mode !== 'create'" class="field field--full">
                  <span class="field__label">{{ t(`${KEY}.roles.title`) }}</span>
                  <p class="field__hint">{{ t(`${KEY}.roles.hint`) }}</p>
                  <RoleAssignmentsEditor :editor="editor" :faculties="faculties" />
                  <p v-if="editor.errors.assignments" class="field__error">
                    {{ editor.errors.assignments }}
                  </p>
                  <p v-else-if="editor.rolesDirty" class="field__note">
                    <i class="bi bi-shield-lock" aria-hidden="true"></i>
                    {{ t(`${KEY}.roles.confirmNote`) }}
                  </p>
                </div>

                <div v-else class="field field--full">
                  <label class="field__label" :for="`${uid}-role`">{{
                    t(`${KEY}.fields.role`)
                  }}</label>
                  <div class="select" :class="{ 'is-invalid': Boolean(editor.errors.role_id) }">
                    <i class="bi bi-person-badge select__icon" aria-hidden="true"></i>
                    <select
                      :id="`${uid}-role`"
                      class="select__field"
                      :disabled="editor.readOnly || editor.roleLocked"
                      :value="editor.draft.role_id"
                      @change="editor.setField('role_id', $event.target.value)"
                    >
                      <option v-if="!editor.draft.role_id" value="">
                        {{ t(`${KEY}.fields.rolePlaceholder`) }}
                      </option>
                      <option v-for="role in editor.roleOptions" :key="role.id" :value="role.id">
                        {{ nameOfRole(role) }}
                      </option>
                    </select>
                    <i class="bi bi-chevron-down select__chev" aria-hidden="true"></i>
                  </div>
                  <p v-if="editor.errors.role_id" class="field__error">
                    {{ editor.errors.role_id }}
                  </p>
                  <p v-else-if="editor.roleLocked" class="field__note">
                    <i class="bi bi-lock-fill" aria-hidden="true"></i>
                    {{ t(`${KEY}.fields.roleLocked.${editor.view?.roleCode || 'instructor'}`) }}
                  </p>
                  <p v-else class="field__hint">{{ t(`${KEY}.fields.roleHint`) }}</p>
                </div>

                <div class="field">
                  <label class="field__label" :for="`${uid}-faculty`">{{
                    t(`${KEY}.fields.faculty`)
                  }}</label>
                  <div class="select">
                    <i class="bi bi-bank select__icon" aria-hidden="true"></i>
                    <select
                      :id="`${uid}-faculty`"
                      class="select__field"
                      :disabled="editor.readOnly"
                      :value="editor.draft.faculty_id"
                      @change="editor.setField('faculty_id', $event.target.value)"
                    >
                      <option value="">{{ t(`${KEY}.fields.none`) }}</option>
                      <option v-for="faculty in faculties" :key="faculty.id" :value="faculty.id">
                        {{ localName(faculty) }}
                      </option>
                    </select>
                    <i class="bi bi-chevron-down select__chev" aria-hidden="true"></i>
                  </div>
                </div>

                <div class="field">
                  <label class="field__label" :for="`${uid}-department`">{{
                    t(`${KEY}.fields.department`)
                  }}</label>
                  <div class="select">
                    <i class="bi bi-diagram-3 select__icon" aria-hidden="true"></i>
                    <select
                      :id="`${uid}-department`"
                      class="select__field"
                      :disabled="editor.readOnly"
                      :value="editor.draft.department_id"
                      @change="editor.setField('department_id', $event.target.value)"
                    >
                      <option value="">{{ t(`${KEY}.fields.none`) }}</option>
                      <GroupedOptions :groups="departmentGroups" />
                    </select>
                    <i class="bi bi-chevron-down select__chev" aria-hidden="true"></i>
                  </div>
                  <p class="field__hint">{{ t(`${KEY}.fields.departmentHint`) }}</p>
                </div>

                <!-- The administrative office, for staff -->
                <div v-if="editor.unitsKnown && editor.staffAccount" class="field">
                  <label class="field__label" :for="`${uid}-unit`">{{
                    t(`${KEY}.fields.unit`)
                  }}</label>
                  <div class="select">
                    <i class="bi bi-diagram-3-fill select__icon" aria-hidden="true"></i>
                    <select
                      :id="`${uid}-unit`"
                      class="select__field"
                      :disabled="editor.readOnly"
                      :value="editor.draft.administrative_unit_id"
                      @change="editor.setField('administrative_unit_id', $event.target.value)"
                    >
                      <option value="">{{ t(`${KEY}.fields.noUnit`) }}</option>
                      <option
                        v-for="option in editor.unitOptions"
                        :key="option.id"
                        :value="option.id"
                      >
                        {{ option.label }}
                      </option>
                    </select>
                    <i class="bi bi-chevron-down select__chev" aria-hidden="true"></i>
                  </div>
                  <p class="field__hint">{{ t(`${KEY}.fields.unitHint`) }}</p>
                </div>
              </div>
            </section>

            <!-- Password -->
            <section class="ue__section">
              <div class="ue__sec-head">
                <h3 class="ue__sec-title">{{ t(`${KEY}.sections.password`) }}</h3>
                <p class="ue__sec-hint">
                  {{
                    editor.mode === 'create'
                      ? t(`${KEY}.sections.passwordHintNew`)
                      : t(`${KEY}.sections.passwordHintEdit`)
                  }}
                </p>
              </div>

              <div class="field">
                <label class="field__label" :for="`${uid}-password`">
                  {{
                    editor.mode === 'create'
                      ? t(`${KEY}.fields.password`)
                      : t(`${KEY}.fields.newPassword`)
                  }}
                </label>
                <div class="pw">
                  <SettingsInput
                    class="pw__field"
                    :disabled="editor.readOnly"
                    icon="bi bi-key"
                    :input-id="`${uid}-password`"
                    :invalid="Boolean(editor.errors.password)"
                    :model-value="editor.draft.password"
                    :placeholder="
                      editor.mode === 'create'
                        ? t(`${KEY}.fields.passwordPlaceholder`)
                        : t(`${KEY}.fields.keepPassword`)
                    "
                    :type="editor.passwordShown ? 'text' : 'password'"
                    @update:model-value="editor.setField('password', $event)"
                  />
                  <div class="pw__tools">
                    <button
                      type="button"
                      class="pw__tool"
                      :aria-label="
                        editor.passwordShown ? t(`${KEY}.fields.hide`) : t(`${KEY}.fields.show`)
                      "
                      :title="
                        editor.passwordShown ? t(`${KEY}.fields.hide`) : t(`${KEY}.fields.show`)
                      "
                      :disabled="!editor.draft.password"
                      @click="editor.toggleReveal()"
                    >
                      <i
                        :class="editor.passwordShown ? 'bi bi-eye-slash' : 'bi bi-eye'"
                        aria-hidden="true"
                      ></i>
                    </button>
                    <button
                      type="button"
                      class="pw__tool"
                      :aria-label="t(`${KEY}.fields.generate`)"
                      :title="t(`${KEY}.fields.generate`)"
                      :disabled="editor.readOnly"
                      @click="editor.suggestPassword()"
                    >
                      <i class="bi bi-shuffle" aria-hidden="true"></i>
                    </button>
                    <button
                      type="button"
                      class="pw__tool"
                      :aria-label="t(`${KEY}.fields.copy`)"
                      :title="t(`${KEY}.fields.copy`)"
                      :disabled="!editor.draft.password"
                      @click="editor.copyPassword()"
                    >
                      <i class="bi bi-clipboard" aria-hidden="true"></i>
                    </button>
                  </div>
                </div>

                <p v-if="editor.errors.password" class="field__error">
                  {{ editor.errors.password }}
                </p>
                <PasswordRules v-if="editor.draft.password" :value="editor.draft.password" />
                <label v-if="editor.draft.password && !editor.readOnly" class="ue__check">
                  <input
                    type="checkbox"
                    :checked="editor.draft.must_change_password"
                    @change="editor.setField('must_change_password', $event.target.checked)"
                  />
                  <span>
                    <strong>{{ t(`${KEY}.fields.mustChange`) }}</strong>
                    <small>{{ t(`${KEY}.fields.mustChangeHint`) }}</small>
                  </span>
                </label>
                <p v-if="editor.generated" class="field__note">
                  <i class="bi bi-info-circle" aria-hidden="true"></i>
                  {{ t(`${KEY}.fields.generatedNote`) }}
                </p>
              </div>
            </section>

            <!-- Status -->
            <section class="ue__section">
              <div class="ue__sec-head">
                <h3 class="ue__sec-title">{{ t(`${KEY}.sections.status`) }}</h3>
                <p class="ue__sec-hint">{{ t(`${KEY}.sections.statusHint`) }}</p>
              </div>

              <div class="status" role="radiogroup" :aria-label="t(`${KEY}.sections.status`)">
                <button
                  v-for="option in STATUS_CHOICES"
                  :key="option.value"
                  type="button"
                  role="radio"
                  class="status__opt"
                  :class="[
                    `status__opt--${option.value}`,
                    { 'is-on': editor.draft.status === option.value },
                  ]"
                  :aria-checked="editor.draft.status === option.value"
                  :disabled="
                    editor.readOnly || editor.statusLocked || editor.draft.status === 'locked'
                  "
                  @click="editor.setField('status', option.value)"
                >
                  <i :class="option.icon" aria-hidden="true"></i>
                  <span class="status__text">
                    <strong>{{ t(`${PAGE}.status.${option.value}`) }}</strong>
                    <small>{{ t(`${KEY}.statusHints.${option.value}`) }}</small>
                  </span>
                </button>
              </div>
              <p v-if="editor.statusLocked" class="field__note">
                <i class="bi bi-lock-fill" aria-hidden="true"></i>
                {{ t(`${KEY}.fields.activeLocked`) }}
              </p>
              <p v-else-if="editor.draft.status === 'locked'" class="field__note">
                <i class="bi bi-lock-fill" aria-hidden="true"></i>
                {{ t(`${KEY}.statusHints.lockedNote`) }}
              </p>

              <p v-if="editor.deactivating" class="ue__warn">
                <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                {{ t(`${KEY}.fields.deactivateWarning`) }}
              </p>
              <p v-else-if="editor.changingRole" class="ue__warn ue__warn--info">
                <i class="bi bi-shield-check" aria-hidden="true"></i>
                {{ t(`${KEY}.fields.roleChangeWarning`) }}
              </p>
            </section>

            <!-- Security (existing accounts) -->
            <section v-if="editor.mode !== 'create' && editor.view" class="ue__section">
              <div class="ue__sec-head">
                <h3 class="ue__sec-title">{{ t(`${KEY}.sections.security`) }}</h3>
                <p class="ue__sec-hint">{{ t(`${KEY}.sections.securityHint`) }}</p>
              </div>
              <UserSecurityPanel
                :key="editor.view.id"
                :can-manage="!editor.readOnly"
                :view="editor.view"
                @changed="$emit('changed')"
                @impersonated="editor.discard()"
              />
            </section>
          </div>

          <footer class="ue__foot">
            <transition name="foot" mode="out-in">
              <div
                v-if="editor.confirmingDiscard"
                key="discard"
                class="ue__foot-row ue__foot-row--warn"
              >
                <p class="ue__status">
                  <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                  {{ t(`${KEY}.discardText`) }}
                </p>
                <div class="ue__foot-actions">
                  <AppButton variant="quiet" @click="editor.keepEditing()">
                    {{ t(`${KEY}.keepEditing`) }}
                  </AppButton>
                  <AppButton
                    icon="bi bi-arrow-counterclockwise"
                    variant="danger"
                    @click="editor.discard()"
                  >
                    {{ t(`${KEY}.discard`) }}
                  </AppButton>
                </div>
              </div>

              <div v-else key="main" class="ue__foot-row">
                <p class="ue__status" role="status" aria-live="polite">
                  <template v-if="editor.serverError">
                    <span class="ue__error">
                      <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>
                      {{ editor.serverError }}
                    </span>
                  </template>
                  <template v-else-if="editor.readOnly">
                    <i class="bi bi-eye" aria-hidden="true"></i>
                    {{ t(`${KEY}.viewOnlyHint`) }}
                  </template>
                  <template v-else-if="editor.dirty">
                    <span class="ue__dot" aria-hidden="true"></span>
                    {{ t(`${KEY}.unsaved`) }}
                  </template>
                  <template v-else-if="editor.mode === 'edit'">{{
                    t(`${KEY}.noChanges`)
                  }}</template>
                </p>

                <div class="ue__foot-actions">
                  <AppButton variant="quiet" @click="editor.requestClose()">
                    {{ editor.readOnly ? t(`${KEY}.close`) : t(`${KEY}.cancel`) }}
                  </AppButton>
                  <AppButton
                    v-if="!editor.readOnly"
                    :disabled="editor.mode === 'edit' && !editor.dirty"
                    icon="bi bi-check2"
                    :loading="editor.saving"
                    variant="primary"
                    @click="editor.save()"
                  >
                    {{ saveLabel }}
                  </AppButton>
                </div>
              </div>
            </transition>
          </footer>
        </aside>
      </div>
    </transition>
  </Teleport>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import GroupedOptions from '@/components/common/GroupedOptions.vue'
import { useOptionGroups } from '@/lib/useOptionGroups'
import { roleName, safeColor } from '@/features/roles/lib/roleIdentity'
import PasswordRules from '@/features/account/ui/components/PasswordRules.vue'
import SettingsInput from '@/features/user-settings/ui/components/SettingsInput.vue'
import RoleAssignmentsEditor from '@/features/users/ui/components/RoleAssignmentsEditor.vue'
import UserAvatar from '@/features/users/ui/components/UserAvatar.vue'
import UserSecurityPanel from '@/features/users/ui/components/UserSecurityPanel.vue'
import { usePanelFocus } from '@/lib/usePanelFocus'
import { initialsOf, localName } from '@/lib/names'

const PAGE = 'pages.usersManagement'
const KEY = 'pages.usersManagement.editor'

/** The states an administrator can put an account in; "locked" is set by the server. */
const STATUS_CHOICES = [
  { value: 'active', icon: 'bi bi-check-circle' },
  { value: 'pending_activation', icon: 'bi bi-hourglass-split' },
  { value: 'suspended', icon: 'bi bi-pause-circle' },
  { value: 'inactive', icon: 'bi bi-slash-circle' },
]

const props = defineProps({
  /** The reactive object returned by useUserEditor. */
  editor: { type: Object, required: true },
  faculties: { type: Array, default: () => [] },
})

/** Something about the account changed from the security section (a lock lifted, …). */
defineEmits(['changed'])

const { t, te, locale } = useI18n()
const uid = `ue-${Math.random().toString(36).slice(2, 8)}`
const titleId = `${uid}-title`

function nameOfRole(role) {
  return roleName(role, { t, te, locale: locale.value })
}

/** The departments under their college, as every department list shows them. */
const { groupChoices } = useOptionGroups()
const departmentGroups = computed(() =>
  groupChoices(props.editor.departmentOptions, {
    value: (option) => option.id,
    label: (option) => localName(option.entity),
    heading: (option) => localName(option.faculty),
  }),
)

// The panel takes the colour of the role the account opens in.
const tone = computed(() => {
  const roleId = props.editor.primaryRoleId || props.editor.draft.role_id
  const role = props.editor.roleById(roleId)
  return safeColor(role?.sidebar_color || props.editor.view?.roleColor)
})

const previewName = computed(() => props.editor.draft.name.trim() || t(`${KEY}.untitled`))
const initials = computed(() => initialsOf(previewName.value))

const saveLabel = computed(() => {
  if (props.editor.saving) return t(`${KEY}.saving`)
  return props.editor.mode === 'edit' ? t(`${KEY}.save`) : t(`${KEY}.create`)
})

/* ---- Focus: moves in on open, stays inside, returns on close ------------------ */

const panelEl = ref(null)
const { focusFirst, restoreFocus, trapTab } = usePanelFocus(panelEl, () => props.editor.open, {
  first: () => (props.editor.readOnly ? '' : 'input:not(:disabled)'),
})
</script>

<style scoped>
.ue {
  position: fixed;
  inset: 0;
  z-index: 95;
  display: flex;
  justify-content: flex-end;
}

.ue__scrim {
  position: absolute;
  inset: 0;
  background: rgba(12, 14, 38, 0.36);
  backdrop-filter: blur(5px);
  -webkit-backdrop-filter: blur(5px);
}

.ue__panel {
  position: relative;
  display: flex;
  flex-direction: column;
  width: min(640px, 100vw);
  height: 100%;
  background: var(--ot-bg);
  box-shadow: var(--ot-shadow-xl);
  outline: none;
}

/* ---- Header ------------------------------------------------------------------ */

.ue__head {
  position: relative;
  flex-shrink: 0;
  padding: 22px 26px;
  background: var(--ot-surface);
  border-bottom: 1px solid var(--ot-border);
  overflow: hidden;
}

.ue__cover {
  position: absolute;
  inset: 0;
  background: radial-gradient(
    120% 130% at 0% 0%,
    color-mix(in srgb, var(--tone) 20%, transparent),
    transparent 58%
  );
  transition: background var(--ot-d-slow) var(--ot-ease);
  pointer-events: none;
}

.ue__orb {
  position: absolute;
  top: -130px;
  inset-inline-start: -50px;
  width: 230px;
  height: 230px;
  border-radius: 50%;
  background: color-mix(in srgb, var(--tone) 60%, #fff);
  filter: blur(38px);
  opacity: 0.45;
  animation: ot-orb-d 15s var(--ot-ease) infinite alternate;
}

.ue__mesh {
  position: absolute;
  inset: 0;
  background-image: radial-gradient(
    color-mix(in srgb, var(--tone) 20%, transparent) 1px,
    transparent 1px
  );
  background-size: 16px 16px;
  -webkit-mask-image: linear-gradient(to bottom, rgba(0, 0, 0, 0.55), transparent 80%);
  mask-image: linear-gradient(to bottom, rgba(0, 0, 0, 0.55), transparent 80%);
}

.ue__head-row {
  position: relative;
  display: flex;
  align-items: center;
  gap: 18px;
}

.ue__titles {
  flex: 1;
  min-width: 0;
}

.ue__eyebrow {
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  letter-spacing: var(--ot-track-wide);
  text-transform: uppercase;
  color: color-mix(in srgb, var(--tone) 80%, #000);
}

.ue__title {
  margin: 4px 0 0;
  font-size: clamp(1.2rem, 2.4vw, 1.55rem);
  font-weight: 700;
  letter-spacing: var(--ot-track-tight);
  line-height: var(--ot-lh-tight);
  color: var(--ot-text);
  overflow-wrap: anywhere;
}

.ue__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-top: 9px;
}

.ue__chip {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  max-width: 100%;
  height: 24px;
  padding: 0 9px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--ot-surface) 70%, transparent);
  border: 1px solid var(--ot-border);
  color: var(--ot-text-muted);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.ue__chip i {
  font-size: 10px;
}

.ue__chip--you {
  border-color: color-mix(in srgb, var(--ot-brand-500) 40%, transparent);
  color: var(--ot-brand-700);
}

.ue__chip--view {
  border-color: color-mix(in srgb, var(--ot-amber) 50%, transparent);
  color: #92400e;
}

.ue__close {
  align-self: flex-start;
  display: grid;
  place-items: center;
  flex-shrink: 0;
  width: 38px;
  height: 38px;
  border-radius: 12px;
  border: 1px solid var(--ot-border);
  background: var(--ot-surface);
  color: var(--ot-text-muted);
  cursor: pointer;
  transition:
    transform var(--ot-d-base) var(--ot-ease-spring),
    color var(--ot-d-fast) var(--ot-ease);
}

.ue__close:hover {
  color: var(--ot-text);
  transform: rotate(90deg);
}

.ue__close:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

/* ---- Body -------------------------------------------------------------------- */

.ue__body {
  flex: 1;
  min-height: 0;
  overflow-y: auto;
  padding: 0 26px 32px;
  scrollbar-width: thin;
  scrollbar-color: var(--ot-border-strong) transparent;
}

.ue__section {
  padding-top: 22px;
}

.ue__section + .ue__section {
  margin-top: 22px;
  border-top: 1px solid var(--ot-border);
}

.ue__sec-head {
  margin-bottom: 16px;
}

.ue__sec-title {
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 600;
  letter-spacing: var(--ot-track-tight);
  color: var(--ot-text);
}

.ue__sec-hint {
  margin: 4px 0 0;
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}

.ue__grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 18px 16px;
}

.field {
  display: grid;
  gap: 7px;
  align-content: start;
  min-width: 0;
}

.field--full {
  grid-column: 1 / -1;
}

.field__label {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
}

.field__hint,
.field__error,
.field__note {
  margin: 0;
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-snug);
}

.field__hint {
  color: var(--ot-text-faint);
}

.field__error {
  color: #be123c;
  font-weight: 600;
  animation: ot-shake 360ms var(--ot-ease);
}

.field__note {
  display: flex;
  align-items: center;
  gap: 7px;
  color: var(--ot-brand-700);
  font-weight: 600;
}

/* Select, matched to the other fields. */
.select {
  position: relative;
  display: flex;
  align-items: center;
  height: 44px;
  border-radius: 12px;
  background: var(--ot-surface);
  border: 1px solid var(--ot-border-strong);
  box-shadow: var(--ot-shadow-xs);
  transition:
    border-color var(--ot-d-base) var(--ot-ease),
    box-shadow var(--ot-d-base) var(--ot-ease);
}

.select:focus-within {
  border-color: var(--ot-brand-500);
  box-shadow: 0 0 0 4px rgba(109, 94, 252, 0.12);
}

.select.is-invalid {
  border-color: var(--ot-danger);
}

.select__icon {
  width: 42px;
  text-align: center;
  color: var(--ot-text-faint);
  pointer-events: none;
}

.select__field {
  flex: 1;
  min-width: 0;
  height: 100%;
  padding-inline-end: 34px;
  border: none;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
  appearance: none;
  outline: none;
  cursor: pointer;
}

.select__field:disabled {
  cursor: not-allowed;
  color: var(--ot-text-muted);
}

.select__chev {
  position: absolute;
  inset-inline-end: 14px;
  font-size: 11px;
  color: var(--ot-text-faint);
  pointer-events: none;
}

/* ---- Status ------------------------------------------------------------------- */

.status {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 10px;
}

.status__opt {
  --st: var(--ot-success);
  display: flex;
  align-items: flex-start;
  gap: 10px;
  padding: 12px 14px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  color: var(--ot-text);
  font: inherit;
  text-align: start;
  cursor: pointer;
  transition:
    border-color var(--ot-d-base) var(--ot-ease),
    box-shadow var(--ot-d-base) var(--ot-ease),
    background var(--ot-d-base) var(--ot-ease);
}

.status__opt--pending_activation {
  --st: var(--ot-cyan);
}

.status__opt--suspended {
  --st: var(--ot-warning);
}

.status__opt--inactive {
  --st: var(--ot-danger);
}

.status__opt i {
  margin-top: 2px;
  font-size: 16px;
  color: var(--st);
}

.status__text {
  display: grid;
  gap: 2px;
}

.status__text strong {
  font-size: var(--ot-t-sm);
  font-weight: 600;
}

.status__text small {
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-snug);
  color: var(--ot-text-muted);
}

.status__opt.is-on {
  border-color: color-mix(in srgb, var(--st) 55%, transparent);
  background: color-mix(in srgb, var(--st) 8%, var(--ot-surface));
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--st) 14%, transparent);
}

.status__opt:disabled {
  cursor: not-allowed;
  opacity: 0.7;
}

.status + .field__note {
  margin-top: 10px;
}

.ue__check {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  margin-top: 6px;
  padding: 12px 14px;
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  cursor: pointer;
}

.ue__check input {
  width: 18px;
  height: 18px;
  margin-top: 2px;
  accent-color: var(--ot-brand-500);
}

.ue__check span {
  display: grid;
  gap: 2px;
}

.ue__check strong {
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
}

.ue__check small {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

@media (max-width: 520px) {
  .status {
    grid-template-columns: minmax(0, 1fr);
  }
}

/* ---- Password ------------------------------------------------------------------ */

.pw {
  display: flex;
  align-items: center;
  gap: 8px;
}

.pw__field {
  flex: 1;
  min-width: 0;
}

.pw__tools {
  display: flex;
  gap: 4px;
  flex-shrink: 0;
}

.pw__tool {
  display: grid;
  place-items: center;
  width: 40px;
  height: 44px;
  border: 1px solid var(--ot-border-strong);
  border-radius: 12px;
  background: var(--ot-surface);
  color: var(--ot-text-muted);
  font-size: 14px;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease),
    border-color var(--ot-d-fast) var(--ot-ease);
}

.pw__tool:hover:not(:disabled) {
  border-color: var(--ot-brand-300);
  color: var(--ot-brand-700);
}

.pw__tool:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.pw__tool:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.ue__warn {
  display: flex;
  align-items: center;
  gap: 9px;
  margin: 12px 0 0;
  padding: 11px 14px;
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, var(--ot-amber) 13%, var(--ot-surface));
  color: #92400e;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  line-height: var(--ot-lh-snug);
}

.ue__warn--info {
  background: color-mix(in srgb, var(--ot-brand-500) 9%, var(--ot-surface));
  color: var(--ot-brand-700);
}

/* ---- Footer --------------------------------------------------------------------- */

.ue__foot {
  flex-shrink: 0;
  padding: 14px 26px;
  background: var(--ot-surface);
  border-top: 1px solid var(--ot-border);
}

.ue__foot-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  min-height: 42px;
}

.ue__status {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.ue__foot-row--warn .ue__status {
  color: #92400e;
}

.ue__foot-row--warn .ue__status i {
  color: var(--ot-amber);
}

.ue__error {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  color: #be123c;
}

.ue__dot {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: var(--ot-amber);
}

.ue__foot-actions {
  display: flex;
  flex-shrink: 0;
  gap: 8px;
}

.foot-enter-active,
.foot-leave-active {
  transition:
    opacity var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-out);
}

.foot-enter-from {
  opacity: 0;
  transform: translateY(8px);
}

.foot-leave-to {
  opacity: 0;
  transform: translateY(-6px);
}

/* ---- Motion: slides in from the reading end -------------------------------------- */

.drawer-enter-active,
.drawer-leave-active {
  transition: opacity var(--ot-d-base) var(--ot-ease);
}

.drawer-enter-active .ue__panel {
  transition: transform var(--ot-d-slow) var(--ot-ease-out);
}

.drawer-leave-active .ue__panel {
  transition: transform var(--ot-d-base) var(--ot-ease);
}

.drawer-enter-from,
.drawer-leave-to {
  opacity: 0;
}

.drawer-enter-from .ue__panel,
.drawer-leave-to .ue__panel {
  transform: translateX(100%);
}

html[dir='rtl'] .drawer-enter-from .ue__panel,
html[dir='rtl'] .drawer-leave-to .ue__panel {
  transform: translateX(-100%);
}

@media (max-width: 640px) {
  .ue__head {
    padding: 18px;
  }

  .ue__body {
    padding-inline: 18px;
  }

  .ue__foot {
    padding: 12px 18px;
  }

  .ue__grid {
    grid-template-columns: minmax(0, 1fr);
  }

  .ue__foot-row {
    flex-direction: column;
    align-items: stretch;
  }

  .ue__foot-actions {
    justify-content: flex-end;
  }
}
</style>
