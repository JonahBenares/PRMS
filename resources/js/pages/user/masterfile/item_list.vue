<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue'
import axios from 'axios'
import searchbox from '@/composables/searchbox.vue'
import pagination from "@/composables/pagination.vue"
import navigation from "@/components/layouts/navigation.vue"

import {
	PlusIcon, ChevronDownIcon, PencilSquareIcon, Bars3Icon
} from '@heroicons/vue/24/solid'

// -------------------
// ROLE: comes from the items API (checked by the server on every fetch)
// -------------------
const isAdmin = ref(false)

// the actions column is shown to everyone (Add / Edit for all, Approve for admin)
const colCount = 5

// -------------------
// SERVER-SIDE TABLE (search / page / per_page all handled by the API)
// -------------------
const items = ref([])
const search = ref('')
const page = ref(1)
const perPage = ref(50)
const total = ref(0)
const lastPage = ref(1)
const loading = ref(false)

let controller = null
let requestId = 0
let searchTimer = null

const fetchData = async () => {
	// cancel the previous request so old responses can't overwrite new ones
	if (controller) controller.abort()
	controller = new AbortController()
	const myId = ++requestId

	loading.value = true

	try {
		const res = await axios.get('/api/items', {
			params: {
				search: search.value.trim(),
				page: page.value,
				per_page: perPage.value
			},
			signal: controller.signal
		})

		if (myId !== requestId) return

		isAdmin.value = !!res.data.is_admin

		items.value = res.data.data
		total.value = res.data.total
		lastPage.value = res.data.last_page

		// current page no longer exists (results shrank): jump to the last one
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

// typing in the search box: wait a moment, go back to page 1, then fetch
watch(search, () => {
	clearTimeout(searchTimer)
	searchTimer = setTimeout(() => {
		if (page.value !== 1) page.value = 1   // the page watcher fetches
		else fetchData()
	}, 350)
})

// changing the page size also goes back to page 1
watch(perPage, () => {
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
// APPROVE (admin only)
// -------------------
const approvingId = ref(null)
const approvingVariantId = ref(null)

// approve a pending ITEM + all of its variants
// (an already-approved item never gets this button: its pending variants are approved one by one)
const approveItem = async (item) => {
	if (!isAdmin.value || approvingId.value) return

	if (!confirm(`Approve item ${item.item_code} and all its variants?`)) return

	try {
		approvingId.value = item.id
		await axios.post(`/api/items/${item.id}/approve`)
		await fetchData()
	} catch (error) {
		console.error('Error approving item:', error)
		alert(error.response?.data?.message || 'Failed to approve item')
	} finally {
		approvingId.value = null
	}
}

// approve ONE variant (the item must already be approved)
const approveVariant = async (item, v) => {
	if (!isAdmin.value || approvingVariantId.value) return

	if (!confirm(`Approve variant ${v.variant_item_code}?`)) return

	try {
		approvingVariantId.value = v.id
		await axios.post(`/api/items/${item.id}/variants/${v.id}/approve`)
		await fetchData()
	} catch (error) {
		console.error('Error approving variant:', error)
		alert(error.response?.data?.message || 'Failed to approve variant')
	} finally {
		approvingVariantId.value = null
	}
}

// -------------------
// EXPAND / COLLAPSE VARIANTS
// -------------------
const expanded = ref({})

const variantsOf = (item) => item.item_variants || []

const toggleVariants = (id) => {
	expanded.value[id] = !expanded.value[id]
}

// clicking anywhere on the item row toggles it (only if it has variants)
const onRowClick = (item) => {
	if (variantsOf(item).length) toggleVariants(item.id)
}

// only items that actually have variants can expand
const expandableItems = computed(() =>
	items.value.filter(i => variantsOf(i).length > 0)
)

const allExpanded = computed(() =>
	expandableItems.value.length > 0 &&
	expandableItems.value.every(i => expanded.value[i.id])
)

const toggleAll = () => {
	const open = !allExpanded.value
	expandableItems.value.forEach(i => (expanded.value[i.id] = open))
}

// -------------------
// OTHER SPECS: click to show the full text
// -------------------
const openSpecs = ref({})

const toggleSpecs = (id) => {
	openSpecs.value[id] = !openSpecs.value[id]
}

const hasSpecs = (v) => !!(v.other_specs && String(v.other_specs).trim())

// -------------------
// IMAGES + HOVER PREVIEW
// -------------------
const imagesOf = (v) =>
	[v.img1, v.img2, v.img3].filter(Boolean).map(n => `/storage/items/${n}`)

const dash = (val) => (val !== null && val !== undefined && String(val).trim() !== '' ? val : '—')

const IMG_SIZE = 220   // width/height of each enlarged photo (px)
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
	if (!hoverImages.value.length) return
	hoverMouse.value = { x: e.clientX, y: e.clientY }
}

const hidePreview = () => {
	hoverImages.value = []
}

// keeps the preview next to the cursor but always inside the screen
const previewStyle = computed(() => {
	const n = hoverImages.value.length
	const width = n * IMG_SIZE + (n - 1) * GAP + PAD * 2
	const height = IMG_SIZE + PAD * 2

	const { x, y } = hoverMouse.value
	const vw = window.innerWidth
	const vh = window.innerHeight

	let left = x + 18
	if (left + width > vw - 8) left = x - width - 18
	left = Math.max(8, left)

	let top = y + 18
	if (top + height > vh - 8) top = vh - height - 8
	top = Math.max(8, top)

	return { left: `${left}px`, top: `${top}px`, zIndex: 9999 }
})
</script>

<template>
	<navigation>
		<section class="items-center justify-center py-8 fade-up">
			<div class="bg-white border border-white/20 rounded-2xl shadow-xl max-w-6xl mx-auto">

				<!-- Header -->
				<div class="px-6 py-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
					<div>
						<h2 class="text-2xl font-bold text-gray-600">Item List</h2>
					</div>
					<div class="flex flex-col sm:flex-row sm:items-center gap-3 w-full sm:w-auto">
						<div class="flex-1 sm:flex-none w-full sm:w-96">
							<searchbox v-model="search" />
						</div>

						<button v-if="expandableItems.length" @click="toggleAll"
							class="px-3 py-2 text-sm border rounded-lg hover:bg-gray-100 transition whitespace-nowrap">
							{{ allExpanded ? 'Collapse all' : 'Expand all' }}
						</button>

						<!-- everyone can add (non-admin items go to admin for approval) -->
						<a href="/masterfile/items/add"
							class="w-full sm:w-auto inline-flex items-center justify-center gap-2
							px-4 py-2 bg-blue-600 text-white text-sm font-medium
							rounded-lg shadow hover:bg-blue-700 transition">
							<PlusIcon class="w-4 h-4" />
							Add Item
						</a>
					</div>
				</div>

				<!-- Top Pagination -->
				<div class="border-b">
					<pagination
						:page="page"
						:per-page="perPage"
						:last-page="lastPage"
						:total="total"
						@update:page="page = $event"
						@update:perPage="perPage = $event"
					/>
				</div>

				<!-- Table -->
				<div :class="['overflow-hidden transition-opacity', loading && items.length ? 'opacity-60' : '']">
					<table class="min-w-full text-sm text-left">
						<thead class="bg-gray-100 sticky top-0 z-10">
							<tr class="text-gray-600 uppercase text-xs tracking-wide">
								<th class="pl-6 pr-4 py-3">Item Code</th>
								<th class="px-4 py-3">Description</th>
								<th class="px-4 py-3">Category</th>
								<th class="px-4 py-3">Subcategory</th>

								<!-- actions column -->
								<th class="pl-4 pr-6 py-3 w-40">
									<div class="flex justify-end">
										<Bars3Icon class="size-4" />
									</div>
								</th>
							</tr>
						</thead>

						<tbody class="divide-y">
							<template v-for="item in items" :key="item.id">

								<!-- MAIN ITEM ROW (click anywhere to expand / collapse) -->
								<tr @click="onRowClick(item)"
									:class="['font-medium text-sm transition',
										variantsOf(item).length ? 'cursor-pointer select-none' : '',
										expanded[item.id] ? 'bg-blue-50/60' : 'hover:bg-gray-50']">

									<td class="pl-6 pr-4 py-2 text-gray-800">
										{{ item.item_code }}
									</td>

									<td class="px-4 py-2">
										<div class="flex items-center gap-2 flex-wrap">
											<span>{{ item.item_description }}</span>
											<span
												class="text-xs font-semibold bg-blue-100 text-blue-700 rounded-full px-2 py-0.5 whitespace-nowrap">
												{{ variantsOf(item).length }}
												{{ variantsOf(item).length === 1 ? 'variant' : 'variants' }}
											</span>

											<!-- pending badges -->
											<span v-if="!item.is_approved"
												class="text-xs font-semibold bg-amber-100 text-amber-700 rounded-full px-2 py-0.5 whitespace-nowrap">
												Pending approval
											</span>
											<span v-else-if="item.pending_variants > 0"
												class="text-xs font-semibold bg-amber-100 text-amber-700 rounded-full px-2 py-0.5 whitespace-nowrap">
												{{ item.pending_variants }} pending
												{{ item.pending_variants === 1 ? 'variant' : 'variants' }}
											</span>
										</div>
									</td>

									<td class="px-4 py-2">
										{{ item.category_name }}
									</td>

									<td class="px-4 py-2">
										{{ item.sub_cat_name }}
									</td>

									<!-- actions -->
									<td class="pl-4 pr-6 py-2">
										<div class="flex items-center justify-end gap-2">
											<!-- Approve: admin only, only while the ITEM itself is pending
											     (approves the item + all its variants).
											     Approved items with new variants: approve per variant below. -->
											<button v-if="isAdmin && !item.is_approved"
												@click.stop="approveItem(item)"
												:disabled="approvingId === item.id"
												class="px-3 py-1 text-xs font-medium text-white bg-green-600 rounded-md hover:bg-green-700 transition disabled:opacity-50">
												{{ approvingId === item.id ? '...' : 'Approve' }}
											</button>

											<!-- Edit: admin edits everything, others can only add variants -->
											<a :href="`/masterfile/items/edit/${item.id}`"
												@click.stop
												class="p-2 -mr-2 rounded-md text-blue-600 hover:bg-blue-100 inline-flex"
												:title="isAdmin ? 'Edit item and variants' : 'View item / add variants'">
												<PencilSquareIcon class="w-4 h-4" />
											</a>
										</div>
									</td>
								</tr>

								<!-- VARIANTS (nested) -->
								<tr v-if="expanded[item.id]">
									<td :colspan="colCount" class="bg-gray-50 p-0">
										<!-- 4px border + 20px left padding = 24px, same as the 24px on the right -->
										<div class="border-l-4 border-blue-600 pl-5 pr-6 py-3 overflow-x-auto">
											<table class="w-full text-xs">
												<thead class="bg-blue-50 text-blue-800 font-semibold">
													<tr>
														<td class="px-2 py-2 whitespace-nowrap">Variant Code</td>
														<td class="px-2 py-2">Part No</td>
														<td class="px-2 py-2">Type</td>
														<td class="px-2 py-2">Model</td>
														<td class="px-2 py-2">Size</td>
														<td class="px-2 py-2">Color</td>
														<td class="px-2 py-2">Material</td>
														<td class="px-2 py-2">UOM</td>
														<td class="px-2 py-2">Rating</td>
														<td class="px-2 py-2 min-w-[160px]">Other Specs</td>
														<td class="px-2 py-2">Images</td>
													</tr>
												</thead>
												<tbody>
													<tr v-for="v in variantsOf(item)" :key="v.id"
														class="text-gray-600 border-t border-gray-200 hover:bg-white align-top">
														<td class="px-2 py-2 whitespace-nowrap">
															<span
																class="text-xs border border-blue-200 bg-white text-blue-700 rounded px-2 py-0.5 font-medium">
																{{ v.variant_item_code }}
															</span>
															<span v-if="!v.is_approved"
																class="ml-1 text-[10px] font-semibold bg-amber-100 text-amber-700 rounded px-1.5 py-0.5">
																Pending
															</span>
															<!-- approve this variant alone (item must already be approved) -->
															<button v-if="isAdmin && !v.is_approved && item.is_approved"
																@click="approveVariant(item, v)"
																:disabled="approvingVariantId === v.id"
																class="ml-1 text-[10px] font-medium text-white bg-green-600 rounded px-1.5 py-0.5 hover:bg-green-700 disabled:opacity-50">
																{{ approvingVariantId === v.id ? '...' : 'Approve' }}
															</button>
														</td>
														<td class="px-2 py-2">{{ dash(v.part_no) }}</td>
														<td class="px-2 py-2">{{ dash(v.type) }}</td>
														<td class="px-2 py-2">{{ dash(v.model) }}</td>
														<td class="px-2 py-2">{{ dash(v.size) }}</td>
														<td class="px-2 py-2">{{ dash(v.color) }}</td>
														<td class="px-2 py-2">{{ dash(v.material) }}</td>
														<td class="px-2 py-2">{{ dash(v.uom) }}</td>
														<td class="px-2 py-2">{{ dash(v.rating) }}</td>

														<!-- Other Specs: 2-line preview, click to expand -->
														<td class="px-2 py-2 max-w-[220px]">
															<p v-if="hasSpecs(v)"
																@click="toggleSpecs(v.id)"
																:class="['cursor-pointer whitespace-pre-line break-words',
																	openSpecs[v.id] ? '' : 'line-clamp-2']"
																:title="openSpecs[v.id] ? 'Click to collapse' : 'Click to read the full text'">
																{{ v.other_specs }}
															</p>
															<span v-else class="text-gray-400">—</span>
														</td>

														<!-- Images: hover anywhere here to see them enlarged -->
														<td class="px-2 py-2">
															<div v-if="imagesOf(v).length"
																class="flex gap-1 p-1 -m-1 rounded cursor-zoom-in hover:bg-blue-50"
																@mouseenter="showPreview($event, v)"
																@mousemove="movePreview"
																@mouseleave="hidePreview">
																<img v-for="(url, i) in imagesOf(v)" :key="i" :src="url"
																	loading="lazy" decoding="async"
																	class="w-7 h-7 rounded object-cover border" />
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
								<td :colspan="colCount" class="py-10 text-center text-gray-400">
									Loading...
								</td>
							</tr>

							<tr v-if="!loading && items.length === 0">
								<td :colspan="colCount" class="py-10 text-center text-gray-500">
									No items found.
								</td>
							</tr>
						</tbody>
					</table>
				</div>

				<!-- Bottom Pagination -->
				<div class="border-t">
					<pagination
						:page="page"
						:per-page="perPage"
						:last-page="lastPage"
						:total="total"
						@update:page="page = $event"
						@update:perPage="perPage = $event"
					/>
				</div>

			</div>
		</section>

		<!-- HOVER PHOTO PREVIEW (on <body> so it sits above the navbar) -->
		<Teleport to="body">
			<div v-if="hoverImages.length"
				:style="previewStyle"
				class="fixed pointer-events-none bg-white rounded-xl shadow-2xl border border-gray-200 p-2 flex gap-2">
				<img v-for="(url, i) in hoverImages" :key="i" :src="url"
					:style="{ width: IMG_SIZE + 'px', height: IMG_SIZE + 'px' }"
					class="rounded-lg object-cover bg-gray-100" />
			</div>
		</Teleport>
	</navigation>
</template>