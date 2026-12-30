<template>
  <div class="qp em">
    <!-- Hero: the page, its numbers, and the plans kept -->
    <header class="qh em__hero">
      <div class="qh__cover" aria-hidden="true">
        <span class="qh__orb qh__orb--a"></span>
        <span class="qh__orb qh__orb--b"></span>
        <span class="qh__mesh"></span>
      </div>
      <div class="qh__body">
        <div class="qh__rig" aria-hidden="true">
          <div class="qh__rig-inner">
            <span class="qh__box qh__box--base"></span>
            <span class="qh__box qh__box--top">
              <i class="bi bi-cone-striped qh__face"></i>
            </span>
          </div>
        </div>
        <div class="qh__text">
          <h1 class="qh__title">{{ t(`${KEY}.title`) }}</h1>
          <p class="qh__subtitle">{{ t(`${KEY}.subtitle`) }}</p>
        </div>
        <div v-if="!isStart" class="qh__actions em__hero-actions">
          <button type="button" class="em__hbtn" @click="plansDrawer = true">
            <i class="bi bi-collection" aria-hidden="true"></i>{{ t(`${KEY}.plans.title`) }}
            <span class="em__hbtn-n">{{ number(plans.length, locale) }}</span>
          </button>
          <button type="button" class="em__hbtn is-new" @click="newPlan">
            <i class="bi bi-plus-lg" aria-hidden="true"></i>{{ t(`${KEY}.plans.new`) }}
          </button>
        </div>
      </div>
      <dl v-if="heroStats.length" class="qh__stats em__stats" :class="`is-${heroStats.length}`">
        <div
          v-for="(stat, index) in heroStats"
          :key="stat.key"
          class="stat"
          :style="{ '--s': index }"
        >
          <dt class="stat__label">
            <i :class="stat.icon" aria-hidden="true"></i>
            {{ t(`${KEY}.stats.${stat.key}`) }}
          </dt>
          <dd class="stat__value" :class="stat.tone ? `stat__value--${stat.tone}` : ''">
            <AppCountUp :delay="index * 70" :value="Number(stat.value || 0)" />
          </dd>
        </div>
      </dl>
    </header>

    <!-- The plan: where it stands, what closes and when -->
    <section class="em__plan" :class="`is-${current.status}`" :aria-label="t(`${KEY}.scope.label`)">
      <header class="em__plan-head">
        <span class="em__plan-icon" aria-hidden="true">
          <i
            :class="
              readOnly
                ? 'bi bi-check2-all'
                : scope.type === 'building'
                  ? 'bi bi-building'
                  : 'bi bi-door-closed'
            "
          ></i>
        </span>
        <div class="em__plan-title">
          <h2>{{ planTitle }}</h2>
          <p>{{ planLead }}</p>
        </div>
        <span class="em__status" :class="`is-${current.status}`">
          {{ t(`${KEY}.plans.statuses.${current.status}`) }}
        </span>
      </header>

      <PlanStepper class="em__stepper" :can-edit="!readOnly" :stage="stage" @go="goStep" />

      <!-- What closes, and when: the form until the plan is prepared -->
      <div v-if="scopeOpen && !current.opening" class="em__form">
        <div class="em__cols">
          <div class="em__col" role="group" aria-labelledby="em-col-what">
            <h3 id="em-col-what" class="em__col-title">
              <span class="em__col-n" aria-hidden="true">1</span>{{ t(`${KEY}.scope.what`) }}
            </h3>
            <div class="em__seg" role="radiogroup" :aria-label="t(`${KEY}.scope.what`)">
              <button
                v-for="type in ['building', 'rooms']"
                :key="type"
                type="button"
                role="radio"
                class="em__seg-item"
                :class="{ 'is-on': scope.type === type }"
                :aria-checked="scope.type === type ? 'true' : 'false'"
                @click="scope.type = type"
              >
                <i
                  :class="type === 'building' ? 'bi bi-building' : 'bi bi-door-closed'"
                  aria-hidden="true"
                ></i>
                {{ t(`${KEY}.scope.types.${type}`) }}
              </button>
            </div>
            <label v-if="scope.type === 'building'" class="em__field">
              <span>{{ t(`${KEY}.scope.building`) }}</span>
              <span class="em__select">
                <select v-model="scope.buildingId">
                  <optgroup v-for="campus in campuses" :key="campus.id" :label="localName(campus)">
                    <option
                      v-for="building in campus.buildings"
                      :key="building.id"
                      :value="building.id"
                    >
                      {{ building.code }} — {{ localName(building) }} ·
                      {{
                        t(`${KEY}.scope.roomsCount`, { n: number(building.rooms.length, locale) })
                      }}
                    </option>
                  </optgroup>
                </select>
                <i class="bi bi-chevron-down" aria-hidden="true"></i>
              </span>
            </label>
            <p v-else class="em__hint">
              <i class="bi bi-arrow-down-circle" aria-hidden="true"></i>
              {{
                scope.roomIds.length
                  ? t(`${KEY}.scope.roomsChosen`, { n: number(scope.roomIds.length, locale) })
                  : t(`${KEY}.scope.roomsHint`)
              }}
            </p>
          </div>

          <div class="em__col" role="group" aria-labelledby="em-col-days">
            <h3 id="em-col-days" class="em__col-title">
              <span class="em__col-n" aria-hidden="true">2</span>{{ t(`${KEY}.scope.days`) }}
            </h3>
            <div class="em__quick" role="group" :aria-label="t(`${KEY}.scope.quick.label`)">
              <button
                v-for="preset in ['today', 'tomorrow', 'week']"
                :key="preset"
                type="button"
                class="em__quick-item"
                :class="{ 'is-on': daysPreset === preset }"
                :aria-pressed="daysPreset === preset ? 'true' : 'false'"
                @click="setDays(preset)"
              >
                {{ t(`${KEY}.scope.quick.${preset}`) }}
              </button>
            </div>
            <div class="em__pair">
              <label class="em__field">
                <span>{{ t(`${KEY}.scope.from`) }}</span>
                <input v-model="scope.from" class="em__input" type="date" />
              </label>
              <label class="em__field">
                <span>{{ t(`${KEY}.scope.to`) }}</span>
                <input v-model="scope.to" class="em__input" :min="scope.from" type="date" />
              </label>
            </div>
          </div>

          <div class="em__col" role="group" aria-labelledby="em-col-hours">
            <h3 id="em-col-hours" class="em__col-title">
              <span class="em__col-n" aria-hidden="true">3</span>{{ t(`${KEY}.scope.hours`) }}
            </h3>
            <div class="em__seg" role="radiogroup" :aria-label="t(`${KEY}.scope.hours`)">
              <button
                v-for="all in [true, false]"
                :key="`${all}`"
                type="button"
                role="radio"
                class="em__seg-item"
                :class="{ 'is-on': scope.allDay === all }"
                :aria-checked="scope.allDay === all ? 'true' : 'false'"
                @click="scope.allDay = all"
              >
                <i :class="all ? 'bi bi-sun' : 'bi bi-clock'" aria-hidden="true"></i>
                {{ t(`${KEY}.scope.${all ? 'allDay' : 'someHours'}`) }}
              </button>
            </div>
            <div v-if="!scope.allDay" class="em__pair">
              <label class="em__field">
                <span>{{ t(`${KEY}.scope.fromTime`) }}</span>
                <input v-model="scope.fromTime" class="em__input" step="900" type="time" />
              </label>
              <label class="em__field">
                <span>{{ t(`${KEY}.scope.toTime`) }}</span>
                <input v-model="scope.toTime" class="em__input" step="900" type="time" />
              </label>
            </div>
            <p v-else class="em__hint">
              <i class="bi bi-info-circle" aria-hidden="true"></i>{{ t(`${KEY}.scope.allDayHint`) }}
            </p>
          </div>
        </div>

        <RoomPicker
          v-if="scope.type === 'rooms'"
          v-model="scope.roomIds"
          class="em__picker"
          :campuses="campuses"
        />

        <footer class="em__form-foot">
          <label class="em__name">
            <i class="bi bi-tag" aria-hidden="true"></i>
            <input
              v-model="scope.name"
              :aria-label="t(`${KEY}.scope.name`)"
              maxlength="160"
              :placeholder="t(`${KEY}.scope.namePlaceholder`)"
              type="text"
            />
          </label>
          <div class="em__buttons">
            <AppButton
              v-if="editing"
              icon="bi bi-arrow-counterclockwise"
              type="button"
              @click="closeScope"
            >
              {{ t(`${KEY}.scope.cancel`) }}
            </AppButton>
            <AppButton
              v-if="current.status === 'draft' && !editing"
              icon="bi bi-trash3"
              :loading="current.removing"
              type="button"
              @click="discarding = true"
            >
              {{ t(`${KEY}.scope.discard`) }}
            </AppButton>
            <AppButton
              v-if="!closure.data"
              :disabled="!scopeReady"
              icon="bi bi-bookmark"
              :loading="current.saving"
              type="button"
              @click="saveDraft()"
            >
              {{ t(`${KEY}.scope.save`) }}
            </AppButton>
            <AppButton
              variant="primary"
              :disabled="!scopeReady"
              icon="bi bi-stars"
              :loading="closure.loading"
              type="button"
              @click="prepare"
            >
              {{ closure.data ? t(`${KEY}.scope.again`) : t(`${KEY}.scope.prepare`) }}
            </AppButton>
          </div>
        </footer>
        <p v-if="closure.stale" class="em__note is-warn">
          <i class="bi bi-hourglass-bottom" aria-hidden="true"></i>{{ t(`${KEY}.scope.stale`) }}
        </p>
      </div>

      <!-- Once prepared or applied: what closes and when, in a line -->
      <div v-else-if="!current.opening" class="em__facts">
        <ul class="em__chips">
          <li class="is-what">
            <i
              :class="scope.type === 'building' ? 'bi bi-building' : 'bi bi-door-closed'"
              aria-hidden="true"
            ></i>
            <template v-if="scope.type === 'building'">
              <bdi>{{ scopeBuilding?.code }}</bdi> {{ localName(scopeBuilding) }}
            </template>
            <template v-else>
              <bdi v-for="room in scopeRooms.slice(0, 6)" :key="room.id" class="em__room">{{
                room.code
              }}</bdi>
              <span v-if="scopeRooms.length > 6" class="em__more"
                >+{{ number(scopeRooms.length - 6, locale) }}</span
              >
            </template>
          </li>
          <li><i class="bi bi-calendar-range" aria-hidden="true"></i>{{ rangeText }}</li>
          <li>
            <i :class="scope.allDay ? 'bi bi-sun' : 'bi bi-clock'" aria-hidden="true"></i>
            <template v-if="scope.allDay">{{ t(`${KEY}.scope.allDay`) }}</template>
            <bdi v-else dir="ltr">{{ scope.fromTime }}–{{ scope.toTime }}</bdi>
          </li>
        </ul>
        <p v-if="appliedLine" class="em__applied">
          <i class="bi bi-check-circle-fill" aria-hidden="true"></i>{{ appliedLine }}
        </p>
        <p v-if="readOnly && scope.reason" class="em__reason">
          <i class="bi bi-chat-left-quote" aria-hidden="true"></i>{{ scope.reason }}
        </p>
        <div v-if="!readOnly" class="em__facts-actions">
          <button type="button" class="em__ghost" @click="editScope">
            <i class="bi bi-pencil-square" aria-hidden="true"></i>{{ t(`${KEY}.scope.edit`) }}
          </button>
          <button
            v-if="current.status === 'draft'"
            type="button"
            class="em__ghost is-quiet"
            :disabled="current.removing"
            @click="discarding = true"
          >
            <i class="bi bi-trash3" aria-hidden="true"></i>{{ t(`${KEY}.scope.discard`) }}
          </button>
        </div>
      </div>
    </section>

    <!-- Something went wrong, or it is on its way -->
    <section v-if="closure.error" class="qempty" role="alert">
      <span class="qempty__icon"
        ><i class="bi bi-exclamation-triangle" aria-hidden="true"></i
      ></span>
      <p class="qempty__text">{{ closure.error }}</p>
    </section>
    <section v-else-if="closure.loading || current.opening" class="em__wait" aria-busy="true">
      <span class="em__wait-text">
        <span class="ot-spinner" aria-hidden="true"></span>
        {{ t(`${KEY}.review.preparing`) }}
      </span>
      <span v-for="n in 4" :key="n" class="em__skel" :style="{ '--i': n }"></span>
    </section>

    <!-- An applied plan: what it did, lecture by lecture -->
    <AppliedRecord v-else-if="applied" :items="applied.items" />

    <!-- Step 2: the lectures affected -->
    <section v-else-if="closure.data" ref="reviewEl" class="em__review" tabindex="-1">
      <header class="em__review-head">
        <div>
          <h2><i class="bi bi-list-check" aria-hidden="true"></i>{{ t(`${KEY}.review.title`) }}</h2>
          <p>{{ t(`${KEY}.review.lead`) }}</p>
        </div>
        <div
          v-if="rows.length"
          class="em__views"
          role="tablist"
          :aria-label="t(`${KEY}.views.label`)"
        >
          <button
            v-for="option in ['table', 'timeline']"
            :key="option"
            type="button"
            role="tab"
            class="em__view"
            :class="{ 'is-on': view === option }"
            :aria-selected="view === option ? 'true' : 'false'"
            @click="setView(option)"
          >
            <i
              :class="option === 'table' ? 'bi bi-table' : 'bi bi-bar-chart-steps'"
              aria-hidden="true"
            ></i>
            {{ t(`${KEY}.views.${option}`) }}
          </button>
        </div>
      </header>

      <p v-if="closure.data.summary?.bookings" class="em__note">
        <i class="bi bi-calendar2-check" aria-hidden="true"></i>
        {{ t(`${KEY}.bookings`, { n: number(closure.data.summary.bookings, locale) }) }}
      </p>

      <div v-if="!rows.length" class="em__empty">
        <span class="em__empty-icon" aria-hidden="true"><i class="bi bi-emoji-smile"></i></span>
        <h3>{{ t(`${KEY}.empty.title`) }}</h3>
        <p>{{ t(`${KEY}.empty.text`) }}</p>
      </div>

      <template v-else>
        <DayStrip :days="days" :selected="day" :show-all="view === 'table'" @pick="pickDay" />

        <div class="em__toolbar">
          <label class="em__search">
            <i class="bi bi-search" aria-hidden="true"></i>
            <input
              v-model="filters.search"
              type="search"
              :aria-label="t(`${KEY}.filters.search`)"
              :placeholder="t(`${KEY}.filters.search`)"
            />
          </label>
          <span v-if="roomsWithLectures.length > 1" class="em__select em__select--sm">
            <select v-model="filters.room" :aria-label="t(`${KEY}.filters.room`)">
              <option value="">{{ t(`${KEY}.filters.allRooms`) }}</option>
              <option v-for="room in roomsWithLectures" :key="room.id" :value="room.id">
                {{ room.code }} · {{ number(room.lectures, locale) }}
              </option>
            </select>
            <i class="bi bi-chevron-down" aria-hidden="true"></i>
          </span>
          <span v-if="departments.length > 1" class="em__select em__select--sm">
            <select v-model="filters.department" :aria-label="t(`${KEY}.filters.department`)">
              <option value="">{{ t(`${KEY}.filters.allDepartments`) }}</option>
              <option v-for="dept in departments" :key="dept.id" :value="dept.id">
                {{ localName(dept) }}
              </option>
            </select>
            <i class="bi bi-chevron-down" aria-hidden="true"></i>
          </span>
          <button v-if="isFiltered" type="button" class="em__clear" @click="clearFilters">
            <i class="bi bi-x-lg" aria-hidden="true"></i>{{ t(`${KEY}.filters.clear`) }}
          </button>
        </div>

        <div class="em__outcomes" role="group" :aria-label="t(`${KEY}.filters.outcome`)">
          <button
            v-for="outcome in ['all', 'attention', 'room', 'move', 'off', 'skip']"
            v-show="outcome === 'all' || outcome === 'attention' || outcomeCounts[outcome]"
            :key="outcome"
            type="button"
            class="em__outcome"
            :class="[`is-${outcome}`, { 'is-on': filters.outcome === outcome }]"
            :aria-pressed="filters.outcome === outcome ? 'true' : 'false'"
            @click="filters.outcome = outcome"
          >
            <i
              v-if="outcome !== 'all'"
              :class="OUTCOME_FILTER_ICONS[outcome]"
              aria-hidden="true"
            ></i>
            {{ t(`${KEY}.filters.outcomes.${outcome}`) }}
            <span class="em__outcome-n">{{ number(outcomeCounts[outcome], locale) }}</span>
          </button>
        </div>

        <!-- One decision for every lecture ticked -->
        <Transition name="em-pop">
          <div
            v-if="selected.size"
            class="em__selbar"
            role="region"
            :aria-label="t(`${KEY}.bulk.label`)"
          >
            <span class="em__selbar-n">
              <i class="bi bi-check2-square" aria-hidden="true"></i
              >{{ t(`${KEY}.bulk.selected`, { n: number(selected.size, locale) }) }}
            </span>
            <span class="em__selbar-actions">
              <button type="button" class="is-room" @click="decideSelected('proposed')">
                <i class="bi bi-magic" aria-hidden="true"></i>{{ t(`${KEY}.bulk.proposed`) }}
              </button>
              <button type="button" class="is-off" @click="decideSelected('call_off')">
                <i class="bi bi-x-octagon" aria-hidden="true"></i>{{ t(`${KEY}.bulk.call_off`) }}
              </button>
              <button type="button" class="is-skip" @click="decideSelected('skip')">
                <i class="bi bi-dash-circle" aria-hidden="true"></i>{{ t(`${KEY}.bulk.skip`) }}
              </button>
            </span>
            <button type="button" class="em__selbar-clear" @click="clearSelection">
              <i class="bi bi-x-lg" aria-hidden="true"></i>{{ t(`${KEY}.bulk.clear`) }}
            </button>
          </div>
        </Transition>

        <template v-if="view === 'table'">
          <div class="em__count">
            <span>{{ t(`${KEY}.table.shown`, { n: number(filtered.length, locale) }) }}</span>
            <span v-if="!selected.size" class="em__count-tip">
              <i class="bi bi-lightbulb" aria-hidden="true"></i>{{ t(`${KEY}.bulk.hint`) }}
            </span>
          </div>
          <p v-if="!filtered.length" class="em__none">
            <i class="bi bi-funnel" aria-hidden="true"></i>{{ t(`${KEY}.table.none`) }}
          </p>
          <ClosureTable
            v-else
            :choices="choices"
            :day-counts="dayCounts"
            :rows="pager.pageItems.value"
            :selected="selected"
            :selection="selection"
            :sort="sort"
            @open="openRow"
            @sort="sortBy"
            @toggle="toggleSelect"
            @toggle-all="toggleAll"
          />
          <AppPagination
            v-if="filtered.length > pager.pageSize.value"
            :from="pager.from.value"
            :page="pager.page.value"
            :page-size="pager.pageSize.value"
            :to="pager.to.value"
            :total="pager.total.value"
            @update:page="pager.setPage"
            @update:page-size="pager.setPageSize"
          />
        </template>
        <ClosureTimeline
          v-else
          :choices="choices"
          :rows="dayRows"
          :window="closedHours"
          @open="openRow"
        />
      </template>
    </section>

    <!-- The start: the plans kept -->
    <PlansGallery
      v-if="isStart"
      class="em__gallery"
      :loading="plansLoading"
      :open-id="current.id"
      :plans="plans"
      @open="openPlan"
    />

    <!-- Step 3: applied together, with one reason (not while what closes is being changed) -->
    <div v-if="closure.data && rows.length && !readOnly && !editing" class="em__bar">
      <div class="em__bar-tally">
        <span class="is-room"
          ><i class="bi bi-arrow-left-right" aria-hidden="true"></i
          >{{ t(`${KEY}.tally.move`, { n: number(tally.move, locale) }) }}</span
        >
        <span class="is-off"
          ><i class="bi bi-x-octagon" aria-hidden="true"></i
          >{{ t(`${KEY}.tally.call_off`, { n: number(tally.call_off, locale) }) }}</span
        >
        <span class="is-skip"
          ><i class="bi bi-dash-circle" aria-hidden="true"></i
          >{{ t(`${KEY}.tally.skip`, { n: number(tally.skip, locale) }) }}</span
        >
      </div>
      <label class="em__bar-reason">
        <i class="bi bi-chat-left-text" aria-hidden="true"></i>
        <input
          ref="reasonEl"
          v-model="scope.reason"
          :aria-label="t(`${KEY}.reason`)"
          maxlength="500"
          :placeholder="t(`${KEY}.reasonPlaceholder`)"
          type="text"
        />
      </label>
      <div class="em__bar-buttons">
        <AppButton
          :disabled="!scopeReady"
          icon="bi bi-bookmark"
          :loading="current.saving"
          type="button"
          @click="saveDraft()"
        >
          {{ t(`${KEY}.scope.save`) }}
        </AppButton>
        <AppButton
          variant="primary"
          :disabled="!moves.length || !scope.reason.trim()"
          icon="bi bi-send-check"
          :loading="applying"
          type="button"
          @click="confirming = true"
        >
          {{ t(`${KEY}.go`) }}
        </AppButton>
      </div>
    </div>
  </div>

  <!-- Every place for one lecture -->
  <AppSidePanel
    :close-label="t(`${KEY}.panel.close`)"
    :eyebrow="t(`${KEY}.panel.eyebrow`)"
    icon="bi bi-signpost-split"
    :open="panel.open && Boolean(panelRow)"
    :title="panelTitle"
    tone="violet"
    @close="panel.open = false"
  >
    <RowOptions
      v-if="panelRow"
      :choice="choices[panelRow.sitting.id]"
      :read-only="readOnly"
      :row="panelRow"
      @choose="(choice) => choose(panelRow.sitting.id, choice)"
    />
  </AppSidePanel>

  <!-- The plans kept, from anywhere on the page -->
  <AppSidePanel
    :close-label="t(`${KEY}.panel.close`)"
    :eyebrow="t(`${KEY}.title`)"
    icon="bi bi-collection"
    :open="plansDrawer"
    :title="t(`${KEY}.plans.title`)"
    tone="violet"
    @close="plansDrawer = false"
  >
    <div class="em__drawer">
      <button type="button" class="em__drawer-new" @click="newPlan">
        <i class="bi bi-plus-lg" aria-hidden="true"></i>{{ t(`${KEY}.plans.new`) }}
      </button>
      <PlansGallery
        compact
        :loading="plansLoading"
        :open-id="current.id"
        :plans="plans"
        @open="openPlan"
      />
    </div>
  </AppSidePanel>

  <AppConfirmDialog
    :cancel-text="t(`${KEY}.back`)"
    :confirm-text="t(`${KEY}.confirm`)"
    :message="
      t(`${KEY}.confirmText`, {
        move: number(tally.move, locale),
        off: number(tally.call_off, locale),
      })
    "
    :open="confirming"
    :title="t(`${KEY}.confirmTitle`)"
    @cancel="confirming = false"
    @confirm="go"
  />
  <AppConfirmDialog
    :cancel-text="t(`${KEY}.back`)"
    :confirm-text="t(`${KEY}.scope.discard`)"
    :message="t(`${KEY}.discardText`)"
    :open="discarding"
    :title="t(`${KEY}.discardTitle`)"
    @cancel="discarding = false"
    @confirm="drop"
  />
</template>

<script setup>
/**
 * Emergency (Phase 6, step 9, part 4): closure plans in three steps. What
 * closes (a building, or rooms chosen anywhere) and when (between two dates,
 * all day or some hours); the lectures affected reviewed in a table grouped
 * by day, or a day's timeline, each with the place proposed for it, filtered,
 * sorted, ticked for one decision together or decided alone in a side panel;
 * applied once with a reason, everyone told. Plans are kept as drafts; an
 * applied plan reads as its record. The plans kept sit on the start screen
 * and in a drawer.
 */
import { computed, nextTick, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppConfirmDialog from '@/components/common/AppConfirmDialog.vue'
import AppCountUp from '@/components/common/AppCountUp.vue'
import AppPagination from '@/components/common/AppPagination.vue'
import AppSidePanel from '@/components/common/AppSidePanel.vue'
import { hoursText, number } from '@/features/emergency/lib/emergency'
import { useEmergencyPage } from '@/features/emergency/model/composables/useEmergencyPage'
import AppliedRecord from '@/features/emergency/ui/components/AppliedRecord.vue'
import ClosureTable from '@/features/emergency/ui/components/ClosureTable.vue'
import ClosureTimeline from '@/features/emergency/ui/components/ClosureTimeline.vue'
import DayStrip from '@/features/emergency/ui/components/DayStrip.vue'
import PlanStepper from '@/features/emergency/ui/components/PlanStepper.vue'
import PlansGallery from '@/features/emergency/ui/components/PlansGallery.vue'
import RoomPicker from '@/features/emergency/ui/components/RoomPicker.vue'
import RowOptions from '@/features/emergency/ui/components/RowOptions.vue'
import { dateFormat, sayDate } from '@/lib/formats'
import { localName } from '@/lib/names'

const { t } = useI18n()
const {
  KEY,
  locale,
  campuses,
  plans,
  plansLoading,
  plansDrawer,
  plansStats,
  scope,
  scopeReady,
  scopeOpen,
  editing,
  editScope,
  closeScope,
  setDays,
  daysPreset,
  scopeBuilding,
  scopeRooms,
  current,
  readOnly,
  closure,
  choices,
  rows,
  view,
  setView,
  day,
  pickDay,
  filters,
  sort,
  sortBy,
  isFiltered,
  clearFilters,
  filtered,
  pager,
  outcomeCounts,
  departments,
  roomsWithLectures,
  days,
  dayRows,
  moves,
  tally,
  selected,
  selection,
  toggleSelect,
  toggleAll,
  clearSelection,
  decideSelected,
  panel,
  panelRow,
  openRow,
  choose,
  applied,
  applying,
  newPlan,
  prepare,
  openPlan,
  saveDraft,
  discard,
  apply,
} = useEmergencyPage()

const confirming = ref(false)
const discarding = ref(false)
const reviewEl = ref(null)
const reasonEl = ref(null)

const OUTCOME_FILTER_ICONS = {
  attention: 'bi bi-exclamation-circle',
  room: 'bi bi-door-open',
  move: 'bi bi-calendar-event',
  off: 'bi bi-x-octagon',
  skip: 'bi bi-dash-circle',
}

/** Nothing open yet: a fresh plan, with the plans kept below it. */
const isStart = computed(() => !closure.data && !applied.value && !current.id)

/** The step a plan is at: choosing what closes, reviewing its lectures, or applied. */
const stage = computed(() => {
  if (applied.value) return 'done'
  if (closure.data && !editing.value) return 'review'
  return 'scope'
})

const planTitle = computed(() => {
  if (scope.name) return scope.name
  return current.status === 'new' ? t(`${KEY}.scope.newTitle`) : t(`${KEY}.scope.untitled`)
})

const planLead = computed(() => t(`${KEY}.steps.leads.${stage.value}`))

const rangeText = computed(() => {
  const from = sayDate(scope.from, locale.value, { weekday: false })
  return scope.to && scope.to !== scope.from
    ? `${from} – ${sayDate(scope.to, locale.value, { weekday: false })}`
    : from
})

const appliedLine = computed(() => {
  const plan = applied.value?.plan
  if (!plan?.applied_at) return ''
  const when = dateFormat(locale.value, {
    day: 'numeric',
    month: 'long',
    hour: '2-digit',
    minute: '2-digit',
  }).format(new Date(plan.applied_at))
  const who = localName(plan.applied_by)
  return who
    ? t(`${KEY}.scope.appliedBy`, { when, name: who })
    : t(`${KEY}.scope.applied`, { when })
})

/** The hero's numbers: what a prepared plan would do, what an applied one did, or the plans kept. */
const heroStats = computed(() => {
  const summary = closure.data?.summary
  if (summary) {
    return [
      { key: 'sittings', icon: 'bi bi-easel', value: summary.sittings },
      { key: 'students', icon: 'bi bi-people', value: summary.students },
      { key: 'room', icon: 'bi bi-door-open', value: summary.room },
      { key: 'move', icon: 'bi bi-calendar-event', value: summary.move },
      { key: 'nowhere', icon: 'bi bi-exclamation-triangle', tone: 'warn', value: summary.nowhere },
      { key: 'rooms', icon: 'bi bi-door-closed', value: summary.rooms },
    ]
  }
  if (applied.value) {
    const counts = applied.value.counts
    return [
      {
        key: 'handled',
        icon: 'bi bi-easel',
        value: counts.room + counts.move + counts.call_off + counts.failed,
      },
      { key: 'room', icon: 'bi bi-door-open', value: counts.room },
      { key: 'move', icon: 'bi bi-calendar-event', value: counts.move },
      { key: 'call_off', icon: 'bi bi-x-octagon', value: counts.call_off },
      { key: 'failed', icon: 'bi bi-exclamation-triangle', tone: 'warn', value: counts.failed },
      {
        key: 'rooms',
        icon: 'bi bi-door-closed',
        value: applied.value.rooms ?? scopeRooms.value.length,
      },
    ]
  }
  if (isStart.value && plans.value.length) {
    return [
      { key: 'drafts', icon: 'bi bi-pencil-square', value: plansStats.value.drafts },
      { key: 'appliedPlans', icon: 'bi bi-check2-circle', value: plansStats.value.applied },
      { key: 'moved', icon: 'bi bi-arrow-left-right', value: plansStats.value.moved },
      { key: 'calledOff', icon: 'bi bi-x-octagon', value: plansStats.value.calledOff },
    ]
  }
  return []
})

/** The hours closed each day, as the timeline shades them. */
const closedHours = computed(() =>
  closure.data?.from_time ? { from: closure.data.from_time, to: closure.data.to_time } : null,
)

/** How many lectures each day holds under the filters, for the table's day headings. */
const dayCounts = computed(() => {
  const out = {}
  for (const row of filtered.value) out[row.sitting.date] = (out[row.sitting.date] || 0) + 1
  return out
})

const panelTitle = computed(() => {
  const row = panelRow.value
  if (!row) return ''
  return `${row.sitting.course?.code ?? ''} · ${hoursText(row.sitting.start, row.sitting.end)}`
})

/** A step clicked: back to what closes, down to the lectures, or on to the reason. */
async function goStep(key) {
  if (key === 'scope') editScope()
  else if (key === 'review') {
    await nextTick()
    reviewEl.value?.scrollIntoView({ behavior: 'smooth', block: 'start' })
  } else if (key === 'apply') {
    reasonEl.value?.focus()
  }
}

async function go() {
  confirming.value = false
  await apply()
}

async function drop() {
  discarding.value = false
  await discard()
}
</script>

<style scoped src="@/features/room-bookings/ui/styles/bookings-page.css"></style>
<style scoped src="@/features/emergency/ui/styles/emergency-page.css"></style>
