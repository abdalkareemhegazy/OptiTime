<template>
  <div class="ra">
    <div v-if="editor.rolesLoading" class="ra__loading" aria-busy="true">
      <span v-for="n in 2" :key="n" class="ra__skeleton"></span>
    </div>

    <p v-else-if="editor.rolesLoadFailed" class="ra__failed" role="alert">
      <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
      {{ t(`${KEY}.loadFailed`) }}
    </p>

    <template v-else>
      <transition-group name="ra-row" tag="ol" class="ra__list">
        <li
          v-for="row in editor.assignments"
          :key="row.key"
          class="ra__card"
          :class="{
            'is-primary': row.role_id === editor.primaryRoleId,
            'is-locked': editor.isLockedRow(row),
            'is-invalid': Boolean(editor.assignmentErrors[row.key]),
          }"
          :style="{ '--role': colorOf(row.role_id) }"
        >
          <span class="ra__rail" aria-hidden="true"></span>

          <div class="ra__top">
            <label class="ra__select">
              <span class="visually-hidden">{{ t(`${KEY}.role`) }}</span>
              <span class="ra__swatch" aria-hidden="true"></span>
              <select
                :disabled="editor.readOnly || editor.isLockedRow(row)"
                :value="row.role_id"
                @change="editor.setAssignment(row.key, 'role_id', $event.target.value)"
              >
                <option v-if="!row.role_id" value="">{{ t(`${KEY}.rolePlaceholder`) }}</option>
                <option v-for="role in optionsFor(row)" :key="role.id" :value="role.id">
                  {{ roleLabel(role) }}
                </option>
              </select>
              <i class="bi bi-chevron-down ra__chev" aria-hidden="true"></i>
            </label>

            <button
              type="button"
              class="ra__primary"
              :class="{ 'is-on': row.role_id === editor.primaryRoleId }"
              :disabled="editor.readOnly || editor.roleLocked || !row.role_id"
              :aria-pressed="row.role_id === editor.primaryRoleId"
              :title="t(`${KEY}.primaryHint`)"
              @click="editor.setPrimary(row.role_id)"
            >
              <i
                :class="row.role_id === editor.primaryRoleId ? 'bi bi-star-fill' : 'bi bi-star'"
                aria-hidden="true"
              ></i>
              {{ t(`${KEY}.primary`) }}
            </button>

            <button
              type="button"
              class="ra__remove"
              :disabled="
                editor.readOnly || editor.isLockedRow(row) || editor.assignments.length < 2
              "
              :aria-label="t(`${KEY}.remove`)"
              :title="t(`${KEY}.remove`)"
              @click="editor.removeAssignment(row.key)"
            >
              <i class="bi bi-x-lg" aria-hidden="true"></i>
            </button>
          </div>

          <!-- Reach -->
          <div class="ra__reach">
            <div class="ra__seg" role="radiogroup" :aria-label="t(`${KEY}.reach`)">
              <button
                v-for="scope in editor.scopesFor(row.role_id)"
                :key="scope"
                type="button"
                role="radio"
                class="ra__seg-btn"
                :class="{ 'is-on': row.scope_type === scope }"
                :aria-checked="row.scope_type === scope"
                :disabled="editor.readOnly"
                @click="editor.setAssignment(row.key, 'scope_type', scope)"
              >
                <i :class="SCOPE_ICONS[scope]" aria-hidden="true"></i>
                {{ t(`${KEY}.scopes.${scope}`) }}
              </button>
            </div>

            <label v-if="row.scope_type !== 'global'" class="ra__select ra__select--target">
              <span class="visually-hidden">{{ t(`${KEY}.scopes.${row.scope_type}`) }}</span>
              <i
                :class="row.scope_type === 'faculty' ? 'bi bi-bank' : 'bi bi-diagram-3'"
                class="ra__icon"
                aria-hidden="true"
              ></i>
              <select
                :disabled="editor.readOnly"
                :value="row.scope_id"
                @change="editor.setAssignment(row.key, 'scope_id', $event.target.value)"
              >
                <option value="">{{ t(`${KEY}.pick.${row.scope_type}`) }}</option>
                <template v-if="row.scope_type === 'faculty'">
                  <option v-for="faculty in faculties" :key="faculty.id" :value="faculty.id">
                    {{ entityName(faculty, locale) }}
                  </option>
                </template>
                <template v-else>
                  <optgroup
                    v-for="faculty in faculties"
                    :key="faculty.id"
                    :label="entityName(faculty, locale)"
                  >
                    <option
                      v-for="department in faculty.departments || []"
                      :key="department.id"
                      :value="department.id"
                    >
                      {{ entityName(department, locale) }}
                    </option>
                  </optgroup>
                </template>
              </select>
              <i class="bi bi-chevron-down ra__chev" aria-hidden="true"></i>
            </label>
            <p v-else class="ra__scope-note">{{ scopeNote(row) }}</p>
          </div>

          <!-- Period -->
          <div class="ra__period">
            <label class="ra__date">
              <span>{{ t(`${KEY}.from`) }}</span>
              <input
                type="date"
                :disabled="editor.readOnly"
                :value="row.starts_at"
                @input="editor.setAssignment(row.key, 'starts_at', $event.target.value)"
              />
            </label>
            <label class="ra__date">
              <span>{{ t(`${KEY}.until`) }}</span>
              <input
                type="date"
                :disabled="editor.readOnly"
                :min="row.starts_at || undefined"
                :value="row.ends_at"
                @input="editor.setAssignment(row.key, 'ends_at', $event.target.value)"
              />
            </label>
            <span v-if="!row.in_force" class="ra__badge">
              <i class="bi bi-hourglass-split" aria-hidden="true"></i>
              {{ t(`${KEY}.notInForce`) }}
            </span>
          </div>

          <p v-if="editor.isLockedRow(row)" class="ra__note">
            <i class="bi bi-lock-fill" aria-hidden="true"></i>
            {{ t(`${KEY}.lockedProfile`) }}
          </p>
          <p v-if="editor.assignmentErrors[row.key]" class="ra__error">
            {{ editor.assignmentErrors[row.key] }}
          </p>
        </li>
      </transition-group>

      <button
        v-if="!editor.readOnly"
        type="button"
        class="ra__add"
        :disabled="!editor.extraRoleOptions.length"
        @click="editor.addAssignment()"
      >
        <i class="bi bi-plus-lg" aria-hidden="true"></i>
        {{ t(`${KEY}.add`) }}
      </button>
    </template>
  </div>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import { entityName } from '@/features/organization/lib/orgStructure'
import { roleName, safeColor } from '@/features/roles/lib/roleIdentity'

const KEY = 'pages.usersManagement.editor.roles'

const SCOPE_ICONS = {
  global: 'bi bi-globe2',
  faculty: 'bi bi-bank',
  department: 'bi bi-diagram-3',
}

const props = defineProps({
  editor: { type: Object, required: true },
  faculties: { type: Array, default: () => [] },
})

const { t, te, locale } = useI18n()

function roleLabel(role) {
  return roleName(role, { t, te, locale: locale.value })
}

function colorOf(roleId) {
  return safeColor(props.editor.roleById(roleId)?.sidebar_color)
}

/** A locked profile role shows only itself; the others choose among extra roles. */
function optionsFor(row) {
  if (props.editor.isLockedRow(row)) {
    const own = props.editor.roleById(row.role_id)
    return own ? [own] : []
  }
  const list = [...props.editor.extraRoleOptions]
  const own = props.editor.roleById(row.role_id)
  if (own && !list.some((role) => role.id === own.id)) list.unshift(own)
  return list
}

function scopeNote(row) {
  const level = props.editor.roleById(row.role_id)?.scope_level
  return level === 'self' ? t(`${KEY}.selfNote`) : t(`${KEY}.globalNote`)
}
</script>

<style scoped>
.ra {
  display: grid;
  gap: 12px;
}

.ra__list {
  display: grid;
  gap: 12px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.ra__card {
  position: relative;
  display: grid;
  gap: 12px;
  padding: 14px 16px 14px 18px;
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, var(--ot-surface) 88%, transparent);
  border: 1px solid var(--ot-border);
  box-shadow: var(--ot-shadow-xs);
  overflow: hidden;
  transition:
    border-color var(--ot-d-base) var(--ot-ease),
    box-shadow var(--ot-d-base) var(--ot-ease);
}

.ra__card.is-primary {
  border-color: color-mix(in srgb, var(--role) 45%, var(--ot-border));
  box-shadow:
    0 0 0 3px color-mix(in srgb, var(--role) 10%, transparent),
    var(--ot-shadow-sm);
}

.ra__card.is-invalid {
  border-color: color-mix(in srgb, var(--ot-danger) 55%, transparent);
}

.ra__rail {
  position: absolute;
  inset-block: 0;
  inset-inline-start: 0;
  width: 4px;
  background: linear-gradient(
    180deg,
    var(--role),
    color-mix(in srgb, var(--role) 40%, transparent)
  );
}

.ra__top {
  display: flex;
  align-items: center;
  gap: 8px;
}

.ra__select {
  position: relative;
  display: flex;
  align-items: center;
  flex: 1;
  min-width: 0;
  height: 40px;
  border-radius: 12px;
  background: var(--ot-surface);
  border: 1px solid var(--ot-border-strong);
  transition: border-color var(--ot-d-base) var(--ot-ease);
}

.ra__select:focus-within {
  border-color: var(--ot-brand-500);
  box-shadow: 0 0 0 4px rgba(109, 94, 252, 0.12);
}

.ra__select select {
  flex: 1;
  min-width: 0;
  height: 100%;
  padding-inline: 8px 30px;
  border: none;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text);
  appearance: none;
  outline: none;
  cursor: pointer;
}

.ra__select select:disabled {
  cursor: not-allowed;
  color: var(--ot-text-muted);
}

.ra__swatch {
  width: 12px;
  height: 12px;
  margin-inline-start: 12px;
  flex-shrink: 0;
  border-radius: 4px;
  background: var(--role);
  box-shadow: 0 2px 6px color-mix(in srgb, var(--role) 40%, transparent);
}

.ra__icon {
  width: 34px;
  text-align: center;
  color: var(--ot-text-faint);
}

.ra__chev {
  position: absolute;
  inset-inline-end: 12px;
  font-size: 11px;
  color: var(--ot-text-faint);
  pointer-events: none;
}

.ra__primary {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 40px;
  padding: 0 12px;
  border: 1px solid var(--ot-border);
  border-radius: 12px;
  background: var(--ot-surface);
  color: var(--ot-text-muted);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 800;
  white-space: nowrap;
  cursor: pointer;
}

.ra__primary.is-on {
  border-color: color-mix(in srgb, var(--role) 45%, transparent);
  background: color-mix(in srgb, var(--role) 12%, transparent);
  color: var(--role);
}

.ra__primary:disabled {
  cursor: default;
}

.ra__remove {
  display: grid;
  place-items: center;
  width: 40px;
  height: 40px;
  flex-shrink: 0;
  border: 1px solid transparent;
  border-radius: 12px;
  background: transparent;
  color: var(--ot-text-faint);
  cursor: pointer;
}

.ra__remove:hover:not(:disabled) {
  border-color: color-mix(in srgb, var(--ot-danger) 40%, transparent);
  color: var(--ot-danger);
}

.ra__remove:disabled {
  opacity: 0.35;
  cursor: not-allowed;
}

.ra__reach {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr);
  align-items: center;
  gap: 10px;
}

.ra__seg {
  display: inline-flex;
  padding: 3px;
  border-radius: 12px;
  background: var(--ot-surface-2);
  border: 1px solid var(--ot-border);
}

.ra__seg-btn {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 6px 10px;
  border: none;
  border-radius: 9px;
  background: transparent;
  color: var(--ot-text-muted);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  white-space: nowrap;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.ra__seg-btn.is-on {
  background: var(--ot-surface);
  color: var(--ot-text);
  box-shadow: var(--ot-shadow-sm);
}

.ra__scope-note {
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

.ra__period {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: 10px;
}

.ra__date {
  display: grid;
  gap: 4px;
  font-size: 0.68rem;
  font-weight: 800;
  color: var(--ot-text-faint);
}

.ra__date input {
  height: 36px;
  padding: 0 10px;
  border: 1px solid var(--ot-border-strong);
  border-radius: 10px;
  background: var(--ot-surface);
  color: var(--ot-text);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
}

.ra__date input:focus {
  outline: none;
  border-color: var(--ot-brand-500);
}

.ra__badge {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 5px 10px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--ot-warning) 14%, transparent);
  color: color-mix(in srgb, var(--ot-warning) 70%, #7c2d12);
  font-size: var(--ot-t-xs);
  font-weight: 700;
}

.ra__note,
.ra__error {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 700;
}

.ra__note {
  color: var(--ot-brand-700);
}

.ra__error {
  color: #be123c;
}

.ra__add {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  height: 42px;
  border: 1.5px dashed var(--ot-border-strong);
  border-radius: var(--ot-r-md);
  background: transparent;
  color: var(--ot-brand-500);
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 800;
  cursor: pointer;
  transition:
    background var(--ot-d-base) var(--ot-ease),
    border-color var(--ot-d-base) var(--ot-ease);
}

.ra__add:hover:not(:disabled) {
  border-color: var(--ot-brand-500);
  background: color-mix(in srgb, var(--ot-brand-500) 6%, transparent);
}

.ra__loading {
  display: grid;
  gap: 12px;
}

.ra__skeleton {
  height: 132px;
  border-radius: var(--ot-r-md);
  background: linear-gradient(
    110deg,
    var(--ot-surface-2) 30%,
    var(--ot-surface) 50%,
    var(--ot-surface-2) 70%
  );
  background-size: 200% 100%;
  animation: ra-shimmer 1.2s linear infinite;
}

.ra__failed {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  color: #be123c;
  font-size: var(--ot-t-sm);
  font-weight: 700;
}

.ra-row-enter-active,
.ra-row-leave-active {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-out);
}

.ra-row-enter-from,
.ra-row-leave-to {
  opacity: 0;
  transform: translateY(-8px) scale(0.98);
}

@keyframes ra-shimmer {
  to {
    background-position: -200% 0;
  }
}

@media (max-width: 560px) {
  .ra__reach {
    grid-template-columns: minmax(0, 1fr);
  }

  .ra__top {
    flex-wrap: wrap;
  }
}

@media (prefers-reduced-motion: reduce) {
  .ra__skeleton {
    animation: none;
  }
}
</style>
