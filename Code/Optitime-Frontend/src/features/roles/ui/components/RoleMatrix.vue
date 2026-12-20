<template>
  <section class="mx" :aria-label="t(`${KEY}.matrix.title`)">
    <header class="mx__head">
      <div class="mx__intro">
        <h2 class="mx__title">{{ t(`${KEY}.matrix.title`) }}</h2>
        <p class="mx__hint">{{ t(`${KEY}.matrix.hint`) }}</p>
      </div>
      <ul class="mx__legend">
        <li>
          <span class="cell is-full" style="--role: var(--ot-brand-500)"
            ><i class="bi bi-check-lg"></i
          ></span>
          {{ t(`${KEY}.matrix.legend.full`) }}
        </li>
        <li>
          <span class="cell is-partial" style="--role: var(--ot-brand-500); --p: 50%"></span>
          {{ t(`${KEY}.matrix.legend.partial`) }}
        </li>
        <li>
          <span class="cell is-none"></span>
          {{ t(`${KEY}.matrix.legend.none`) }}
        </li>
      </ul>
    </header>

    <div v-if="rows.length" class="mx__scroll" @mouseleave="hotCol = -1">
      <table class="mx__table">
        <thead>
          <tr>
            <th class="mx__corner" scope="col">{{ t(`${KEY}.matrix.capability`) }}</th>
            <th
              v-for="(view, col) in views"
              :key="view.id"
              scope="col"
              class="mx__role"
              :class="{ 'is-hot': hotCol === col, 'is-inactive': !view.role.is_active }"
              :style="{ '--role': view.color, '--k': col }"
              @mouseenter="hotCol = col"
            >
              <button
                type="button"
                class="mx__role-btn"
                :title="t(`${KEY}.matrix.openRole`, { role: view.name })"
                @click="$emit('open', view)"
              >
                <RoleEmblem
                  :color="view.color"
                  :icon="view.icon"
                  :initials="view.initials"
                  :muted="!view.role.is_active"
                  size="sm"
                />
                <span class="mx__role-name">{{ view.name }}</span>
                <span class="mx__role-pct">{{ Math.round(view.coverage.ratio * 100) }}%</span>
              </button>
            </th>
          </tr>
        </thead>

        <tbody v-for="domain in rows" :key="domain.key">
          <tr class="mx__domain">
            <th :colspan="views.length + 1" scope="colgroup" :style="{ '--tone': domain.color }">
              <span class="mx__domain-inner">
                <i :class="domain.icon" aria-hidden="true"></i>
                {{ domainName(domain.key) }}
                <span class="mx__domain-count">{{ domain.resources.length }}</span>
              </span>
            </th>
          </tr>
          <tr v-for="resource in domain.resources" :key="resource.key" class="mx__row">
            <th scope="row" class="mx__res">
              <i :class="resource.icon" aria-hidden="true"></i>
              <span>{{ resource.label }}</span>
            </th>
            <td
              v-for="(cell, col) in resource.cells"
              :key="cell.key"
              :class="{ 'is-hot': hotCol === col }"
              @mouseenter="hotCol = col"
            >
              <span
                class="cell"
                :class="`is-${cell.level}`"
                :style="{ '--role': cell.color, '--p': `${cell.share}%` }"
                role="img"
                :aria-label="cell.title"
                :title="cell.title"
              >
                <i v-if="cell.level === 'full'" class="bi bi-check-lg" aria-hidden="true"></i>
              </span>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <p v-else class="mx__empty">
      <i class="bi bi-search" aria-hidden="true"></i>
      {{ t(`${KEY}.matrix.noMatch`) }}
    </p>
  </section>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { accessLevel } from '@/features/roles/lib/permissionCatalog'
import { useCatalogLabels } from '@/features/roles/lib/useCatalogLabels'
import RoleEmblem from '@/features/roles/ui/components/RoleEmblem.vue'

const KEY = 'pages.rolesManagement'

const props = defineProps({
  views: { type: Array, required: true },
  catalog: { type: Object, required: true },
  query: { type: String, default: '' },
})

defineEmits(['open'])

const { t } = useI18n()
const { domainName, resourceName, actionName } = useCatalogLabels()
const hotCol = ref(-1)

/** Rows grouped by domain, each cell already resolved to a level and a tooltip. */
const rows = computed(() => {
  const query = props.query.trim().toLowerCase()
  const listSeparator = t(`${KEY}.matrix.listSeparator`)
  return props.catalog.domains
    .map((domain) => {
      const areaName = domainName(domain.key)
      const resources = domain.resources
        .map((resource) => ({ resource, label: resourceName(resource) }))
        .filter(
          ({ label }) =>
            !query || label.toLowerCase().includes(query) || areaName.toLowerCase().includes(query),
        )
        .map(({ resource, label }) => ({
          key: resource.key,
          icon: resource.icon,
          label,
          cells: props.views.map((view) => {
            const actions = resource.actions.filter((item) => view.granted.has(item.code))
            const level = accessLevel(view.granted, resource)
            const what = actions.length
              ? actions.map((item) => actionName(item.action, resource)).join(listSeparator)
              : t(`${KEY}.matrix.legend.none`)
            return {
              key: `${view.id}:${resource.key}`,
              level,
              color: view.color,
              share: Math.round((actions.length / resource.actions.length) * 100),
              title: `${view.name} · ${label}: ${what}`,
            }
          }),
        }))
      return { key: domain.key, icon: domain.icon, color: domain.color, resources }
    })
    .filter((domain) => domain.resources.length)
})
</script>

<style scoped>
.mx {
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  box-shadow: var(--ot-shadow-sm);
  overflow: hidden;
  animation: ot-rise 560ms var(--ot-ease-out) backwards;
}

.mx__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 12px 24px;
  padding: 18px 22px;
  border-bottom: 1px solid var(--ot-border-soft);
}

.mx__title {
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 600;
  letter-spacing: var(--ot-track-tight);
  color: var(--ot-text);
}

.mx__hint {
  margin: 3px 0 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.mx__legend {
  display: flex;
  flex-wrap: wrap;
  gap: 16px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.mx__legend li {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

/* ---- Table -------------------------------------------------------------------- */

.mx__scroll {
  max-height: min(72vh, 760px);
  overflow: auto;
  scrollbar-width: thin;
  scrollbar-color: var(--ot-border-strong) transparent;
}

.mx__table {
  width: 100%;
  border-collapse: separate;
  border-spacing: 0;
}

.mx__table th,
.mx__table td {
  border-bottom: 1px solid var(--ot-border-soft);
}

.mx__corner,
.mx__role {
  position: sticky;
  top: 0;
  z-index: 3;
  background: color-mix(in srgb, var(--ot-surface) 94%, transparent);
  backdrop-filter: blur(8px);
  -webkit-backdrop-filter: blur(8px);
}

.mx__corner {
  inset-inline-start: 0;
  z-index: 4;
  min-width: 230px;
  padding: 14px 22px;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  letter-spacing: var(--ot-track-wide);
  text-transform: uppercase;
  text-align: start;
  vertical-align: bottom;
  color: var(--ot-text-faint);
}

.mx__role {
  min-width: 112px;
  padding: 10px 6px 12px;
  vertical-align: bottom;
  transition: background var(--ot-d-fast) var(--ot-ease);
  animation: ot-rise 520ms var(--ot-ease-out) backwards;
  animation-delay: calc(160ms + var(--k) * 60ms);
}

.mx__role::after {
  content: '';
  position: absolute;
  inset-inline: 14px;
  bottom: -1px;
  height: 3px;
  border-radius: 3px 3px 0 0;
  background: var(--role);
  transform: scaleX(0.3);
  opacity: 0.5;
  transition:
    transform var(--ot-d-base) var(--ot-ease-spring),
    opacity var(--ot-d-base) var(--ot-ease);
}

.mx__role.is-hot::after {
  transform: none;
  opacity: 1;
}

.mx__role-btn {
  display: grid;
  justify-items: center;
  gap: 6px;
  width: 100%;
  padding: 4px;
  border: none;
  border-radius: 12px;
  background: transparent;
  font: inherit;
  cursor: pointer;
  transition: background var(--ot-d-fast) var(--ot-ease);
}

.mx__role-btn:hover {
  background: color-mix(in srgb, var(--role) 8%, transparent);
}

.mx__role-btn:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.mx__role-name {
  max-width: 120px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  line-height: var(--ot-lh-snug);
  color: var(--ot-text);
  text-align: center;
}

.mx__role-pct {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--role);
  font-variant-numeric: tabular-nums;
}

.mx__role.is-inactive .mx__role-name {
  color: var(--ot-text-faint);
}

/* Domain headings: the label stays in view while the table scrolls sideways. */
.mx__domain th {
  padding: 0;
  background: var(--ot-surface-2);
  text-align: start;
}

.mx__domain-inner {
  position: sticky;
  inset-inline-start: 0;
  display: inline-flex;
  align-items: center;
  gap: 9px;
  padding: 10px 22px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  letter-spacing: var(--ot-track-wide);
  text-transform: uppercase;
  color: var(--ot-text-muted);
}

.mx__domain-inner i {
  display: grid;
  place-items: center;
  width: 24px;
  height: 24px;
  border-radius: 8px;
  background: color-mix(in srgb, var(--tone) 14%, transparent);
  color: var(--tone);
  font-size: 12px;
  letter-spacing: 0;
}

.mx__domain-count {
  padding: 1px 7px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font-size: var(--ot-t-2xs);
  letter-spacing: 0;
}

.mx__res {
  position: sticky;
  inset-inline-start: 0;
  z-index: 2;
  padding: 11px 22px;
  background: var(--ot-surface);
  text-align: start;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
  white-space: nowrap;
}

.mx__res i {
  margin-inline-end: 10px;
  font-size: 14px;
  color: var(--ot-text-faint);
}

.mx__row td {
  text-align: center;
  transition: background var(--ot-d-fast) var(--ot-ease);
}

.mx__row:hover th,
.mx__row:hover td {
  background: color-mix(in srgb, var(--ot-brand-500) 4%, var(--ot-surface));
}

.mx__row td.is-hot {
  background: color-mix(in srgb, var(--ot-brand-500) 5%, var(--ot-surface));
}

.mx__row:hover td.is-hot {
  background: color-mix(in srgb, var(--ot-brand-500) 10%, var(--ot-surface));
}

.mx__table tbody:last-child tr:last-child th,
.mx__table tbody:last-child tr:last-child td {
  border-bottom: none;
}

/* ---- Cells ---------------------------------------------------------------------- */

.cell {
  display: inline-grid;
  place-items: center;
  width: 22px;
  height: 22px;
  border-radius: 50%;
  vertical-align: middle;
  transition: transform var(--ot-d-base) var(--ot-ease-spring);
}

td:hover .cell {
  transform: scale(1.2);
}

.cell.is-full {
  background: var(--role);
  color: #fff;
  font-size: 13px;
  box-shadow: 0 4px 10px -4px color-mix(in srgb, var(--role) 80%, transparent);
}

/* A ring filled to the share of actions granted. */
.cell.is-partial {
  background: conic-gradient(
    var(--role) var(--p),
    color-mix(in srgb, var(--role) 16%, transparent) 0
  );
  -webkit-mask: radial-gradient(circle, transparent 5px, #000 5.5px);
  mask: radial-gradient(circle, transparent 5px, #000 5.5px);
}

.cell.is-none {
  width: 8px;
  height: 8px;
  background: var(--ot-border-strong);
}

.mx__empty {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 10px;
  margin: 0;
  padding: 48px 22px;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text-muted);
}

@media (max-width: 720px) {
  .mx__head {
    padding: 16px 18px;
  }

  .mx__corner,
  .mx__res {
    min-width: 170px;
    padding-inline: 16px;
  }

  .mx__domain-inner {
    padding-inline: 16px;
  }
}
</style>
