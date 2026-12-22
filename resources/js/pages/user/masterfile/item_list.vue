<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue'
import axios from 'axios'
import searchbox from '@/composables/searchbox.vue'
import pagination from "@/composables/pagination.vue"
import navigation from "@/components/layouts/navigation.vue"
import { useRole } from '@/composables/useRole'

import {
	PlusIcon, ChevronDownIcon, PencilSquareIcon, EyeIcon, Bars3Icon
} from '@heroicons/vue/24/solid'

// admin: everything. power user: view + add. user: view only.
const { isAdmin, canAdd } = useRole()
const canAddItems = computed(() => canAdd('items'))
const colCount = 5

// is_approved: 0 = pending, 1 = approved, 2 = declined
const PENDING = 0
const APPROVED = 1
const DECLINED = 2

// -------------------
// SERVER-SIDE TABLE
// -------------------
const items = ref([])
const search = ref('')
const page = ref(1)
const perPage = ref(50)
const total = ref(0)
const lastPage = ref(1)
const loading = ref(false)

const status = ref('all')
const statusTabs = [
	{ value: 'all', label: 'All' },
	{ value: 'pending', label: 'Pending' },
	{ value: 'declined', label: 'Declined' },
]
const STATUS_CODE = { pending: PENDING, declined: DECLINED }

const columns = [
	{ key: 'item_code', label: 'Item Code', class: 'pl-6 pr-4 w-32' },
	{ key: 'item_description', label: 'Description', class: 'px-4' },
	{ key: 'category_name', label: 'Category', class: 'px-4 w-40' },
	{ key: 'sub_cat_name', label: 'Subcategory', class: 'px-4 w-40' },
]

const sortBy = ref('')
const sortDir = ref('asc')

const toggleSort = (key) => {
	if (sortBy.value === key) {
		sortDir.value = sortDir.value === 'asc' ? 'desc' : 'asc'
	} else {
		sortBy.value = key
		sortDir.value = 'asc'
	}
}

let controller = null
let requestId = 0
let searchTimer = null

const fetchData = async () => {
	if (controller) controller.abort()
	controller = new AbortController()
	const myId = ++requestId

	loading.value = true

	try {
		const res = await axios.get('/api/items', {
			params: {
				search: search.value.trim(),
				status: status.value,
				sort_by: sortBy.value,
				sort_dir: sortDir.value,
				page: page.value,
				per_page: perPage.value
			},
			signal: controller.signal
		})

		if (myId !== requestId) return

		items.value = res.data.data
		total.value = res.data.total
		lastPage.value = res.data.last_page

		if (status.value !== 'all') {
			items.value.forEach(i => {
				if (variantsOf(i).length) expanded.value[i.id] = true
			})
		}

		if (res.data.last_page > 0 && page.value > res.data.last_page) {
			page.value = res.data.last_page
		}
	} catch (error) {
		if (axios.isCancel(error) || error.code === 'ERR_CANCELED') return
		console.error('Error loading items:', error)
	} finally {
		if (myId === requestId) loading.value = false
	}
}

watch(search, () => {
	clearTimeout(searchTimer)
	searchTimer = setTimeout(() => {
		if (page.value !== 1) page.value = 1
		else fetchData()
	}, 350)
})

watch([status, sortBy, sortDir, perPage], () => {
	if (page.value !== 1) page.value = 1
	else fetchData()
})

watch(page, fetchData)
onMounted(fetchData)

onUnmounted(() => {
	clearTimeout(searchTimer)
	if (controller) controller.abort()
})

// -------------------
// APPROVE / DECLINE (admin only)
// -------------------
const busy = ref('')
const isBusy = (key) => busy.value === key
const declining = ref(null)   // { key, url, title }
const declineReason = ref('')
const reasonBox = ref(null)

// put the cursor in the box as soon as the modal opens
watch(reasonBox, (box) => box?.focus())

// close the decline modal if admin access is removed
watch(isAdmin, (admin) => {
	if (!admin) declining.value = null
})

const send = async (key, url, body = {}) => {
	try {
		busy.value = key
		await axios.post(url, body)
		declining.value = null
		await fetchData()
	} catch (error) {
		console.error(error)
		alert(error.response?.data?.message || 'Action failed')
	} finally {
		busy.value = ''
	}
}

const approveItem = (item) => {
	if (busy.value || !confirm(`Approve item ${item.item_code} and its pending variants?`)) return
	send(`item-approve-${item.id}`, `/api/items/${item.id}/approve`)
}

const approveVariant = (item, v) => {
	if (busy.value || !confirm(`Approve variant ${v.variant_item_code}?`)) return
	send(`variant-approve-${v.id}`, `/api/items/${item.id}/variants/${v.id}/approve`)
}

const declineItem = (item) => {
	declineReason.value = ''
	declining.value = {
		key: `item-decline-${item.id}`,
		url: `/api/items/${item.id}/decline`,
		title: `Decline item ${item.item_code} and all its variants`
	}
}

const declineVariant = (item, v) => {
	declineReason.value = ''
	declining.value = {
		key: `variant-decline-${v.id}`,
		url: `/api/items/${item.id}/variants/${v.id}/decline`,
		title: `Decline variant ${v.variant_item_code}`
	}
}

const submitDecline = () => {
	const remarks = declineReason.value.trim()
	if (!remarks || busy.value) return
	send(declining.value.key, declining.value.url, { remarks })
}

// -------------------
// ROW ACTION (edit for admin, view for others)
// -------------------
const actionTitle = computed(() => {
	if (isAdmin.value) return 'Edit item and variants'
	return canAddItems.value ? 'View item / add variants' : 'View item'
})

// -------------------
// EXPAND / COLLAPSE
// -------------------
const expanded = ref({})
const variantsOf = (item) => item.item_variants || []

const visibleVariants = (item) => {
	const all = variantsOf(item)
	if (status.value === 'all' || item.is_approved !== APPROVED) return all
	return all.filter(v => v.is_approved === STATUS_CODE[status.value])
}

const onRowClick = (item) => {
	if (variantsOf(item).length) expanded.value[item.id] = !expanded.value[item.id]
}

const expandableItems = computed(() => items.value.filter(i => variantsOf(i).length > 0))

const allExpanded = computed(() =>
	expandableItems.value.length > 0 &&
	expandableItems.value.every(i => expanded.value[i.id])
)

const toggleAll = () => {
	const open = !allExpanded.value
	expandableItems.value.forEach(i => (expanded.value[i.id] = open))
}

const openSpecs = ref({})
const toggleSpecs = (id) => (openSpecs.value[id] = !openSpecs.value[id])
const hasSpecs = (v) => !!(v.other_specs && String(v.other_specs).trim())

// -------------------
// IMAGES + HOVER PREVIEW
// -------------------
// ?v= forces the browser to reload a replaced photo
const imagesOf = (v) =>
	[v.img1, v.img2, v.img3]
		.filter(Boolean)
		.map(n => `/storage/items/${n}?v=${Date.parse(v.updated_at) || 0}`)

const dash = (val) => (val !== null && val !== undefined && String(val).trim() !== '' ? val : '—')

const IMG_SIZE = 220
const GAP = 8
const PAD = 8

const hoverImages = ref([])
const hoverMouse = ref({ x: 0, y: 0 })

const showPreview = (e, v) => {
	const imgs = imagesOf(v)
	if (!imgs.length) return
	hoverImages.value = imgs
	hoverMouse.value = { x: e.clientX, y: e.clientY }
}

const movePreview = (e) => {
	if (hoverImages.value.length) hoverMouse.value = { x: e.clientX, y: e.clientY }
}

const hidePreview = () => (hoverImages.value = [])

const previewStyle = computed(() => {
	const n = hoverImages.value.length
	const width = n * IMG_SIZE + (n - 1) * GAP + PAD * 2
	const height = IMG_SIZE + PAD * 2
	const { x, y } = hoverMouse.value

	let left = x + 18
	if (left + width > window.innerWidth - 8) left = x - width - 18
	left = Math.max(8, left)

	let top = y + 18
	if (top + height > window.innerHeight - 8) top = window.innerHeight - height - 8
	top = Math.max(8, top)

	return { left: `${left}px`, top: `${top}px`, zIndex: 9999 }
})
</script>

<template>
	<navigation>
		<section class="items-center justify-center py-8 fade-up">
			<div class="bg-white border border-white/20 rounded-2xl shadow-xl max-w-6xl mx-auto">

				<!-- Header -->
				<div class="px-6 py-5 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
					<div class="flex items-center gap-4 flex-wrap">
						<h2 class="text-2xl font-bold text-gray-600 whitespace-nowrap">Item List</h2>

						<div class="flex items-center gap-2">
							<button v-for="tab in statusTabs" :key="tab.value" @click="status = tab.value"
								:class="['px-3 py-1.5 text-sm font-medium rounded-full border transition',
									status === tab.value
										? (tab.value === 'pending' ? 'bg-amber-100 text-amber-700 border-amber-300'
											: tab.value === 'declined' ? 'bg-red-100 text-red-700 border-red-300'
											: 'bg-blue-600 text-white border-blue-600')
										: 'bg-white text-gray-600 hover:bg-gray-100']">
								{{ tab.label }}
							</button>
						</div>
					</div>

					<div class="flex flex-col sm:flex-row sm:items-center gap-3 w-full lg:w-auto">
						<div class="flex-1 lg:flex-none w-full lg:w-80">
							<searchbox v-model="search" />
						</div>

						<button v-if="expandableItems.length" @click="toggleAll"
							class="px-3 py-2 text-sm border rounded-lg hover:bg-gray-100 transition whitespace-nowrap">
							{{ allExpanded ? 'Collapse all' : 'Expand all' }}
						</button>

						<a v-if="canAddItems" href="/masterfile/items/add"
							class="w-full sm:w-auto inline-flex items-center justify-center gap-2 whitespace-nowrap px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg shadow hover:bg-blue-700 transition">
							<PlusIcon class="w-4 h-4" />
							Add Item
						</a>
					</div>
				</div>

				<div class="border-b border-t">
					<pagination :page="page" :per-page="perPage" :last-page="lastPage" :total="total"
						@update:page="page = $event" @update:perPage="perPage = $event" />
				</div>

				<!-- Table -->
				<div :class="['overflow-x-auto transition-opacity', loading && items.length ? 'opacity-60' : '']">
					<table class="w-full min-w-[960px] table-fixed text-sm text-left">
						<thead class="bg-gray-100 sticky top-0 z-10">
							<tr class="text-gray-600 uppercase text-xs tracking-wide">
								<th v-for="col in columns" :key="col.key" :class="['py-3', col.class]"
									:aria-sort="sortBy === col.key ? (sortDir === 'asc' ? 'ascending' : 'descending') : 'none'">
									<button type="button" @click="toggleSort(col.key)"
										class="inline-flex items-center gap-1 uppercase font-bold hover:text-blue-600">
										{{ col.label }}
										<ChevronDownIcon :class="['w-3 h-3 transition',
											sortBy === col.key ? 'text-blue-600' : 'opacity-30',
											sortBy === col.key && sortDir === 'asc' ? 'rotate-180' : '']" />
									</button>
								</th>
								<th class="pl-4 pr-6 py-3 w-60">
									<div class="flex justify-end">
										<Bars3Icon class="size-4" />
									</div>
								</th>
							</tr>
						</thead>

						<tbody class="divide-y">
							<template v-for="item in items" :key="item.id">

								<tr @click="onRowClick(item)"
									:class="['font-medium text-sm transition',
										variantsOf(item).length ? 'cursor-pointer select-none' : '',
										item.is_approved === DECLINED ? 'bg-red-100 hover:bg-red-200/70'
										: expanded[item.id] ? 'bg-blue-50/60' : 'hover:bg-gray-50']"
									:title="item.is_approved === DECLINED ? 'Declined' : null">

									<td class="pl-6 pr-4 py-2 text-gray-800">{{ item.item_code }}</td>

									<td class="px-4 py-2">
										<div class="flex items-center gap-2 flex-wrap">
											<span>{{ item.item_description }}</span>
											<span class="text-xs font-semibold bg-blue-100 text-blue-700 rounded-full px-2 py-0.5 whitespace-nowrap">
												{{ variantsOf(item).length }}
												{{ variantsOf(item).length === 1 ? 'variant' : 'variants' }}
											</span>

											<span v-if="item.is_approved === PENDING"
												class="text-xs font-semibold bg-amber-100 text-amber-700 rounded-full px-2 py-0.5 whitespace-nowrap">
												Pending approval
											</span>
											<span v-else-if="item.is_approved === APPROVED && item.pending_variants > 0"
												class="text-xs font-semibold bg-amber-100 text-amber-700 rounded-full px-2 py-0.5 whitespace-nowrap">
												{{ item.pending_variants }} pending
											</span>
										</div>
									</td>

									<td class="px-4 py-2">{{ item.category_name }}</td>
									<td class="px-4 py-2">{{ item.sub_cat_name }}</td>

									<td class="pl-4 pr-6 py-2">
										<div class="flex items-center justify-end gap-2">
											<template v-if="isAdmin && item.is_approved === PENDING">
												<button @click.stop="declineItem(item)" :disabled="!!busy"
													class="px-3 py-1 text-xs font-medium text-white bg-red-600 rounded-md hover:bg-red-700 transition disabled:opacity-50">
													Decline
												</button>
												<button @click.stop="approveItem(item)" :disabled="!!busy"
													class="px-3 py-1 text-xs font-medium text-white bg-green-600 rounded-md hover:bg-green-700 transition disabled:opacity-50">
													{{ isBusy(`item-approve-${item.id}`) ? '...' : 'Approve' }}
												</button>
											</template>

											<a :href="`/masterfile/items/edit/${item.id}`" @click.stop
												class="p-2 -mr-2 rounded-md text-blue-600 hover:bg-blue-100 inline-flex"
												:title="actionTitle" :aria-label="actionTitle">
												<component :is="isAdmin ? PencilSquareIcon : EyeIcon" class="w-4 h-4" />
											</a>
										</div>
									</td>
								</tr>

								<!-- VARIANTS -->
								<tr v-if="expanded[item.id]">
									<td :colspan="colCount" class="bg-gray-50 p-0">
										<div class="border-l-4 border-blue-600 pl-5 pr-6 py-3 overflow-x-auto">
											<table class="w-full text-xs">
												<thead class="bg-blue-50 text-blue-800 font-semibold">
													<tr>
														<td class="px-2 py-2 whitespace-nowrap">Variant Code</td>
														<td class="px-2 py-2 whitespace-nowrap">Part No</td>
														<td class="px-2 py-2 whitespace-nowrap">Part No SEMT</td>
														<td class="px-2 py-2 whitespace-nowrap">Part No NKK</td>
														<td class="px-2 py-2 whitespace-nowrap">Part No Niigata</td>
														<td class="px-2 py-2">Type</td>
														<td class="px-2 py-2">Model</td>
														<td class="px-2 py-2">Size</td>
														<td class="px-2 py-2">Color</td>
														<td class="px-2 py-2">Material</td>
														<td class="px-2 py-2">Rating</td>
														<td class="px-2 py-2 min-w-[160px]">Other Specs</td>
														<td class="px-2 py-2">Images</td>
													</tr>
												</thead>
												<tbody>
													<tr v-for="v in visibleVariants(item)" :key="v.id"
														:class="['text-gray-600 border-t border-gray-200 align-top',
															v.is_approved === DECLINED ? 'bg-red-100' : 'hover:bg-white']"
														:title="v.is_approved === DECLINED ? 'Declined' : null">
														<td class="px-2 py-2 whitespace-nowrap">
															<span class="text-xs border border-blue-200 bg-white text-blue-700 rounded px-2 py-0.5 font-medium">
																{{ v.variant_item_code }}
															</span>
															<span v-if="v.is_approved === PENDING"
																class="ml-1 text-[10px] font-semibold bg-amber-100 text-amber-700 rounded px-1.5 py-0.5">
																Pending
															</span>

															<template v-if="isAdmin && v.is_approved === PENDING">
																<button @click="declineVariant(item, v)" :disabled="!!busy"
																	class="ml-1 text-[10px] font-medium text-white bg-red-600 rounded px-1.5 py-0.5 hover:bg-red-700 disabled:opacity-50">
																	Decline
																</button>
																<button v-if="item.is_approved === APPROVED" @click="approveVariant(item, v)" :disabled="!!busy"
																	class="ml-1 text-[10px] font-medium text-white bg-green-600 rounded px-1.5 py-0.5 hover:bg-green-700 disabled:opacity-50">
																	{{ isBusy(`variant-approve-${v.id}`) ? '...' : 'Approve' }}
																</button>
															</template>
														</td>
														<td class="px-2 py-2">{{ dash(v.part_no) }}</td>
														<td class="px-2 py-2">{{ dash(v.part_no_semt) }}</td>
														<td class="px-2 py-2">{{ dash(v.part_no_nkk) }}</td>
														<td class="px-2 py-2">{{ dash(v.part_no_niigata) }}</td>
														<td class="px-2 py-2">{{ dash(v.type) }}</td>
														<td class="px-2 py-2">{{ dash(v.model) }}</td>
														<td class="px-2 py-2">{{ dash(v.size) }}</td>
														<td class="px-2 py-2">{{ dash(v.color) }}</td>
														<td class="px-2 py-2">{{ dash(v.material) }}</td>
														<td class="px-2 py-2">{{ dash(v.rating) }}</td>

														<td class="px-2 py-2 max-w-[220px]">
															<p v-if="hasSpecs(v)" @click="toggleSpecs(v.id)"
																:class="['cursor-pointer whitespace-pre-line break-words', openSpecs[v.id] ? '' : 'line-clamp-2']"
																:title="openSpecs[v.id] ? 'Click to collapse' : 'Click to read the full text'">
																{{ v.other_specs }}
															</p>
															<span v-else class="text-gray-400">—</span>
														</td>

														<td class="px-2 py-2">
															<div v-if="imagesOf(v).length"
																class="flex gap-1 p-1 -m-1 rounded cursor-zoom-in hover:bg-blue-50"
																@mouseenter="showPreview($event, v)" @mousemove="movePreview"
																@mouseleave="hidePreview">
																<img v-for="(url, i) in imagesOf(v)" :key="i" :src="url"
																	loading="lazy" decoding="async" class="w-7 h-7 rounded object-cover border" />
															</div>
															<span v-else class="text-gray-400">—</span>
														</td>
													</tr>
												</tbody>
											</table>
										</div>
									</td>
								</tr>
							</template>

							<tr v-if="loading && items.length === 0">
								<td :colspan="colCount" class="py-10 text-center text-gray-400">Loading...</td>
							</tr>
							<tr v-if="!loading && items.length === 0">
								<td :colspan="colCount" class="py-10 text-center text-gray-500">
									No {{ status === 'all' ? '' : status + ' ' }}items found.
								</td>
							</tr>
						</tbody>
					</table>
				</div>

				<div class="border-t">
					<pagination :page="page" :per-page="perPage" :last-page="lastPage" :total="total"
						@update:page="page = $event" @update:perPage="perPage = $event" />
				</div>
			</div>
		</section>

		<Teleport to="body">
			<div v-if="declining" class="fixed inset-0 z-[9999] flex items-center justify-center bg-black/40 p-4"
				@keydown.esc="!busy && (declining = null)">
				<div class="w-full max-w-md bg-white rounded-xl shadow-2xl p-5" role="dialog" aria-modal="true">
					<h3 class="text-lg font-semibold text-gray-800 mb-3">{{ declining.title }}</h3>

					<div class="text-sm text-red-800 bg-red-50 border border-red-200 rounded-lg px-3 py-2 mb-4">
						Declined records are <strong>permanently deleted after 1 week</strong> and cannot be restored.
						The requester can submit a new request.
					</div>

					<label class="form-label">Reason for Decline <span class="text-red-500">*</span></label>
					<textarea ref="reasonBox" v-model="declineReason" rows="4" maxlength="500"
						class="block w-full border border-gray-300 rounded-lg px-3 py-2 text-sm text-gray-800 bg-white focus:outline-none focus:ring-2 focus:ring-red-300"
						placeholder="Enter the reason..."></textarea>
					<p class="text-xs text-gray-400 text-right">{{ declineReason.length }}/500</p>

					<div class="flex justify-end gap-2 mt-4">
						<button @click="declining = null" :disabled="!!busy"
							class="px-4 py-2 text-sm border rounded-lg hover:bg-gray-100 disabled:opacity-50">
							Cancel
						</button>
						<button @click="submitDecline" :disabled="!declineReason.trim() || !!busy"
							class="px-4 py-2 text-sm font-medium text-white bg-red-600 rounded-lg hover:bg-red-700 disabled:opacity-50 disabled:cursor-not-allowed">
							{{ busy ? 'Please wait...' : 'Decline' }}
						</button>
					</div>
				</div>
			</div>
		</Teleport>

		<Teleport to="body">
			<div v-if="hoverImages.length" :style="previewStyle"
				class="fixed pointer-events-none bg-white rounded-xl shadow-2xl border border-gray-200 p-2 flex gap-2">
				<img v-for="(url, i) in hoverImages" :key="i" :src="url"
					:style="{ width: IMG_SIZE + 'px', height: IMG_SIZE + 'px' }"
					class="rounded-lg object-cover bg-gray-100" />
			</div>
		</Teleport>
	</navigation>
</template>