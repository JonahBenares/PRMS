<script setup>
import { ref, reactive, computed, watch, onMounted, onUnmounted } from 'vue'
import axios from 'axios'
import searchbox from '@/composables/searchbox.vue'
import pagination from "@/composables/pagination.vue"
import navigation from "@/components/layouts/navigation.vue"
import modal from "@/components/modal.vue"
import { useRole } from '@/composables/useRole'
import {
	Bars3Icon, PencilSquareIcon, PlusIcon, XMarkIcon, ChevronRightIcon, ChevronDownIcon
} from '@heroicons/vue/24/solid'

// admin: everything. power user: view + add. user: view only.
const { isAdmin, canAdd } = useRole()
const canAddCategory = computed(() => canAdd('category'))
const showActions = computed(() => isAdmin.value || canAddCategory.value)
const colCount = computed(() => (showActions.value ? 2 : 1))

// -------------------
// TABLE
// -------------------
const cat_list = ref([])
const search = ref('')
const page = ref(1)
const perPage = ref(10)
const total = ref(0)
const lastPage = ref(0)
const loading = ref(false)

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
let searchTimer = null

const fetchData = async () => {
	controller?.abort()
	const current = (controller = new AbortController())
	loading.value = true

	try {
		const { data } = await axios.get('/api/categories', {
			params: {
				page: page.value,
				per_page: perPage.value,
				search: search.value.trim(),
				sort_by: sortBy.value,
				sort_dir: sortDir.value
			},
			signal: current.signal
		})

		cat_list.value = data.data
		total.value = data.total
		lastPage.value = data.last_page

		if (page.value > data.last_page) page.value = data.last_page
	} catch (err) {
		if (axios.isCancel(err)) return
		console.error(err)
		cat_list.value = []
		total.value = 0
		lastPage.value = 0
	} finally {
		if (controller === current) loading.value = false
	}
}

// go back to page 1; the page watcher fetches if the page changed
const reload = () => {
	if (page.value !== 1) page.value = 1
	else fetchData()
}

watch(search, () => {
	clearTimeout(searchTimer)
	searchTimer = setTimeout(reload, 350)
})
watch([perPage, sortBy, sortDir], reload)
watch(page, fetchData)

onMounted(fetchData)
onUnmounted(() => {
	clearTimeout(searchTimer)
	controller?.abort()
})

// -------------------
// MODAL STATE
// -------------------
const showModal = ref(false)
const isSaving = ref(false)
const isEdit = ref(false)
const isSub = ref(false)
const parentCategory = ref(null)

const emptyRow = () => ({ sub_cat_name: '', error: '' })

const modalCategory = reactive({ id: null, category_name: '' })
const categoryError = ref('')
const categorySubRows = ref([emptyRow()])   // optional subs for a new category

const modalSubCategory = reactive({ id: null, sub_cat_name: '' })   // edit one
const subCategoryError = ref('')
const subCategoryRows = ref([emptyRow()])   // add many to an existing category

const hasPermission = computed(() => (isEdit.value ? isAdmin.value : canAddCategory.value))

// close the modal if the role changes while it is open
watch(hasPermission, (allowed) => {
	if (!allowed) showModal.value = false
})

// -------------------
// VALIDATION
// -------------------
const normalize = (str) => (str || '').trim().toLowerCase()

const categoryExists = (name, excludeId = null) =>
	cat_list.value.some(cat =>
		cat.id !== excludeId && normalize(cat.category_name) === normalize(name)
	)

const subCategoryExists = (name, categoryId, excludeId = null) =>
	!!cat_list.value.find(cat => cat.id === categoryId)?.subcategories?.some(sub =>
		sub.id !== excludeId && normalize(sub.sub_cat_name) === normalize(name)
	)

// flags duplicates inside the rows, plus names that already exist
const validateRows = (rows, existsCheck = null) => {
	const counts = {}

	rows.forEach(row => {
		const key = normalize(row.sub_cat_name)
		if (key) counts[key] = (counts[key] || 0) + 1
	})

	rows.forEach(row => {
		const key = normalize(row.sub_cat_name)

		if (!key) row.error = ''
		else if (counts[key] > 1) row.error = 'Duplicate name entered.'
		else if (existsCheck?.(key)) row.error = 'This subcategory name already exists.'
		else row.error = ''
	})
}

const validateCategorySubRows = () => validateRows(categorySubRows.value)
const validateSubCategoryRows = () => validateRows(
	subCategoryRows.value,
	(name) => subCategoryExists(name, parentCategory.value?.id)
)

watch(() => modalCategory.category_name, (val) => {
	categoryError.value = normalize(val) && categoryExists(val, modalCategory.id)
		? 'This category name already exists.'
		: ''
})

watch(() => modalSubCategory.sub_cat_name, (val) => {
	subCategoryError.value =
		normalize(val) && subCategoryExists(val, parentCategory.value?.id, modalSubCategory.id)
			? 'This subcategory name already exists.'
			: ''
})

const canSave = computed(() => {
	if (isSaving.value || !hasPermission.value) return false

	if (!isSub.value) {
		if (!normalize(modalCategory.category_name) || categoryError.value) return false
		return isEdit.value || !categorySubRows.value.some(row => row.error)
	}

	if (isEdit.value) {
		return !!normalize(modalSubCategory.sub_cat_name) && !subCategoryError.value
	}

	return subCategoryRows.value.some(row => normalize(row.sub_cat_name)) &&
		subCategoryRows.value.every(row => !row.error)
})

// -------------------
// MODAL ACTIONS
// -------------------
const openAddModal = (parent = null) => {
	if (!canAddCategory.value) return

	isEdit.value = false
	isSub.value = !!parent
	parentCategory.value = parent

	if (parent) {
		subCategoryRows.value = [emptyRow()]
	} else {
		Object.assign(modalCategory, { id: null, category_name: '' })
		categoryError.value = ''
		categorySubRows.value = [emptyRow()]
	}

	showModal.value = true
}

const openEditModal = (item, sub = false, parent = null) => {
	if (!isAdmin.value) return

	isEdit.value = true
	isSub.value = sub
	parentCategory.value = parent

	if (sub) {
		Object.assign(modalSubCategory, { id: item.id, sub_cat_name: item.sub_cat_name })
		subCategoryError.value = ''
	} else {
		Object.assign(modalCategory, { id: item.id, category_name: item.category_name })
		categoryError.value = ''
	}

	showModal.value = true
}

const addCategorySubRow = () => {
	categorySubRows.value.push(emptyRow())
}

const removeCategorySubRow = (index) => {
	categorySubRows.value.splice(index, 1)
	validateCategorySubRows()
}

const addSubCategoryRow = () => {
	subCategoryRows.value.push(emptyRow())
}

const removeSubCategoryRow = (index) => {
	subCategoryRows.value.splice(index, 1)
	validateSubCategoryRows()
}

// -------------------
// SAVE
// -------------------
const applyRowErrors = (rows, messages) => {
	if (!Array.isArray(messages)) return
	messages.forEach((msg, i) => {
		if (msg && rows[i]) rows[i].error = msg
	})
}

const saveCategory = async () => {
	const category_name = modalCategory.category_name.trim()

	if (isEdit.value) {
		await axios.put(`/api/update_category/${modalCategory.id}`, { category_name })
		return
	}

	const subNames = categorySubRows.value.map(row => row.sub_cat_name.trim()).filter(Boolean)
	const { data } = await axios.post('/api/new_category', { category_name })

	if (subNames.length) {
		await axios.post('/api/new_subcategory', { category_id: data.id, sub_cat_name: subNames })
	}
}

const saveSubCategory = async () => {
	if (isEdit.value) {
		await axios.put(`/api/update_subcategory/${modalSubCategory.id}`, {
			sub_cat_name: modalSubCategory.sub_cat_name.trim()
		})
		return
	}

	// drop blank rows so server errors line up with the inputs
	subCategoryRows.value = subCategoryRows.value.filter(row => row.sub_cat_name.trim())

	await axios.post('/api/new_subcategory', {
		category_id: parentCategory.value.id,
		sub_cat_name: subCategoryRows.value.map(row => row.sub_cat_name.trim())
	})
}

const saveItem = async () => {
	if (!canSave.value) return

	try {
		isSaving.value = true
		await (isSub.value ? saveSubCategory() : saveCategory())
		await fetchData()
		showModal.value = false
	} catch (err) {
		const errs = err.response?.status === 422 ? err.response.data.errors : null

		if (!errs) {
			console.error(err)
			alert(err.response?.data?.message || 'Failed to save')
		} else if (!isSub.value) {
			categoryError.value = errs.category_name?.[0] || ''
			applyRowErrors(categorySubRows.value, errs.sub_cat_name)
		} else if (isEdit.value) {
			subCategoryError.value = errs.sub_cat_name?.[0] || 'Invalid subcategory name.'
		} else {
			applyRowErrors(subCategoryRows.value, errs.sub_cat_name)
		}
	} finally {
		isSaving.value = false
	}
}

// -------------------
// COLLAPSIBLE SUBCATEGORIES
// -------------------
const expanded = ref(new Set())
const isExpanded = (id) => expanded.value.has(id)

const toggle = (id) => {
	const next = new Set(expanded.value)
	next.has(id) ? next.delete(id) : next.add(id)
	expanded.value = next
}

const expandableIds = computed(() =>
	cat_list.value.filter(cat => cat.subcategories?.length).map(cat => cat.id)
)

const allExpanded = computed(() =>
	expandableIds.value.length > 0 && expandableIds.value.every(id => expanded.value.has(id))
)

const toggleAll = () => {
	expanded.value = new Set(allExpanded.value ? [] : expandableIds.value)
}
</script>

<template>
	<navigation>
		<section class="items-center justify-center py-8 fade-up">
			<div class="bg-white border border-white/20 rounded-2xl shadow-xl max-w-6xl mx-auto">
				<!-- Header -->
				<div class="px-6 py-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
					<h2 class="text-2xl font-bold text-gray-600">Categories</h2>

					<div class="flex flex-col sm:flex-row sm:items-center gap-3 w-full sm:w-auto">
						<div class="flex-1 sm:flex-none w-full sm:w-96">
							<searchbox v-model="search" />
						</div>

						<button v-if="canAddCategory" @click="openAddModal()"
							class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg shadow hover:bg-blue-700 transition">
							<PlusIcon class="w-4 h-4" />
							Add Category
						</button>
					</div>
				</div>

				<div class="border-b">
					<pagination :page="page" :per-page="perPage" :last-page="lastPage" :total="total"
						@update:page="page = $event" @update:perPage="perPage = $event" />
				</div>

				<!-- Table -->
				<div :class="['overflow-hidden transition-opacity', loading && cat_list.length ? 'opacity-60' : '']">
					<div class="flex justify-end px-6 py-2 text-xs">
						<button @click="toggleAll" :disabled="!expandableIds.length"
							class="text-blue-600 hover:underline disabled:opacity-40 disabled:no-underline disabled:cursor-default">
							{{ allExpanded ? 'Collapse all' : 'Expand all' }}
						</button>
					</div>

					<table class="min-w-full text-sm text-left">
						<thead class="bg-gray-100 sticky top-0 z-10">
							<tr class="text-gray-600 uppercase text-xs tracking-wide">
								<th class="px-6 py-3"
									:aria-sort="sortBy === 'category_name' ? (sortDir === 'asc' ? 'ascending' : 'descending') : 'none'">
									<button type="button" @click="toggleSort('category_name')"
										class="inline-flex items-center gap-1 uppercase font-bold hover:text-blue-600">
										Name
										<ChevronDownIcon :class="['w-3 h-3 transition',
											sortBy === 'category_name' ? 'text-blue-600' : 'opacity-30',
											sortBy === 'category_name' && sortDir === 'asc' ? 'rotate-180' : '']" />
									</button>
								</th>
								<th v-if="showActions" class="px-6 py-3 w-1">
									<div class="flex justify-center">
										<Bars3Icon class="size-4" />
									</div>
								</th>
							</tr>
						</thead>

						<tbody class="divide-y">
							<template v-for="category in cat_list" :key="category.id">
								<tr class="font-medium transition-colors"
									:class="category.subcategories?.length ? 'cursor-pointer hover:bg-gray-50' : ''"
									@click="category.subcategories?.length && toggle(category.id)">
									<td class="px-6 py-2 text-gray-800">
										<div class="flex items-center gap-2">
											<span class="p-1 text-gray-500" :class="{ 'opacity-30': !category.subcategories?.length }">
												<ChevronRightIcon class="w-4 h-4 transition-transform duration-200"
													:class="{ 'rotate-90': isExpanded(category.id) }" />
											</span>
											<span>{{ category.category_name }}</span>
											<span v-if="category.subcategories?.length"
												class="text-xs font-normal text-blue-600 bg-blue-50 rounded-full px-2 py-0.5">
												{{ category.subcategories.length }}
												{{ category.subcategories.length === 1 ? 'subcategory' : 'subcategories' }}
											</span>
										</div>
									</td>

									<td v-if="showActions" class="px-6 py-2 text-right">
										<div class="flex justify-end gap-1">
											<button v-if="isAdmin" @click.stop="openEditModal(category)" title="Edit"
												class="p-2 rounded-md text-blue-600 hover:bg-blue-50">
												<PencilSquareIcon class="w-4 h-4" />
											</button>
											<button v-if="canAddCategory" @click.stop="openAddModal(category)" title="Add subcategory"
												class="p-2 rounded-md text-green-600 hover:bg-green-50">
												<PlusIcon class="w-4 h-4" />
											</button>
										</div>
									</td>
								</tr>

								<template v-if="isExpanded(category.id)">
									<tr v-for="sub in category.subcategories" :key="sub.id"
										class="bg-gray-50/50 hover:bg-gray-50 text-gray-600">
										<td class="py-2 pl-14 pr-6">
											<div class="border-l-2 border-blue-100 pl-4">{{ sub.sub_cat_name }}</div>
										</td>
										<td v-if="showActions" class="px-6 py-2 text-right align-middle">
											<button v-if="isAdmin" @click="openEditModal(sub, true, category)" title="Edit subcategory"
												class="p-2 rounded-md text-blue-500 hover:bg-blue-50">
												<PencilSquareIcon class="w-4 h-4" />
											</button>
										</td>
									</tr>
								</template>
							</template>

							<tr v-if="loading && !cat_list.length">
								<td :colspan="colCount" class="py-10 text-center text-gray-400">Loading...</td>
							</tr>
							<tr v-if="!loading && !cat_list.length">
								<td :colspan="colCount" class="py-10 text-center text-gray-500">No categories found.</td>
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

		<!-- teleported to <body> so the navigation can't overlap it -->
		<Teleport to="body">
			<modal v-model="showModal">
				<template #title>
					{{ isEdit ? 'Edit' : 'Add' }} {{ isSub ? 'Subcategory' : 'Category' }}
				</template>

				<template #close-icon>
					<XMarkIcon class="w-5 h-5" />
				</template>

				<div v-if="isSub">
					<label class="text-sm font-medium">Category</label>
					<input type="text" :value="parentCategory?.category_name" readonly
						class="mt-1 mb-4 w-full border rounded-lg px-3 py-2 text-sm bg-gray-100 cursor-not-allowed" />
				</div>

				<!-- category: add or edit -->
				<div v-if="!isSub">
					<label class="text-sm font-medium">Category Name <span class="text-red-500">*</span></label>
					<input v-model="modalCategory.category_name" placeholder="Enter category name"
						:class="['mt-1 w-full border rounded-lg px-3 py-2 text-sm', categoryError ? 'input-error' : '']" />
					<span v-if="categoryError" class="text-red-500 text-xs">{{ categoryError }}</span>

					<div v-if="!isEdit" class="mt-4">
						<label class="text-sm font-medium">
							Subcategories (optional)
							<span class="text-xs font-normal text-gray-500">({{ categorySubRows.length }})</span>
						</label>

						<div v-for="(row, index) in categorySubRows" :key="index" class="mt-2">
							<div class="flex items-center gap-2">
								<input v-model="row.sub_cat_name" @input="validateCategorySubRows"
									placeholder="Enter subcategory name"
									:class="['w-full border rounded-lg px-3 py-2 text-sm', row.error ? 'input-error' : '']" />
								<button v-if="categorySubRows.length > 1" @click="removeCategorySubRow(index)" type="button"
									class="p-2 rounded-md text-red-500 hover:bg-red-50 shrink-0">
									<XMarkIcon class="w-4 h-4" />
								</button>
							</div>
							<span v-if="row.error" class="text-red-500 text-xs">{{ row.error }}</span>
						</div>

						<button @click="addCategorySubRow" type="button"
							class="mt-3 inline-flex items-center gap-1 text-sm text-blue-600 hover:text-blue-700">
							<PlusIcon class="w-4 h-4" />
							Add subcategory
						</button>
					</div>
				</div>

				<!-- subcategory: edit one -->
				<div v-else-if="isEdit">
					<label class="text-sm font-medium">Subcategory Name <span class="text-red-500">*</span></label>
					<input v-model="modalSubCategory.sub_cat_name" placeholder="Enter subcategory name"
						:class="['mt-1 w-full border rounded-lg px-3 py-2 text-sm', subCategoryError ? 'input-error' : '']" />
					<span v-if="subCategoryError" class="text-red-500 text-xs">{{ subCategoryError }}</span>
				</div>

				<!-- subcategory: add many -->
				<div v-else>
					<label class="text-sm font-medium">
						Subcategory Name(s) <span class="text-red-500">*</span>
						<span class="text-xs font-normal text-gray-500">({{ subCategoryRows.length }})</span>
					</label>

					<div v-for="(row, index) in subCategoryRows" :key="index" class="mt-2">
						<div class="flex items-center gap-2">
							<input v-model="row.sub_cat_name" @input="validateSubCategoryRows"
								placeholder="Enter subcategory name"
								:class="['w-full border rounded-lg px-3 py-2 text-sm', row.error ? 'input-error' : '']" />
							<button v-if="subCategoryRows.length > 1" @click="removeSubCategoryRow(index)" type="button"
								class="p-2 rounded-md text-red-500 hover:bg-red-50 shrink-0">
								<XMarkIcon class="w-4 h-4" />
							</button>
						</div>
						<span v-if="row.error" class="text-red-500 text-xs">{{ row.error }}</span>
					</div>

					<button @click="addSubCategoryRow" type="button"
						class="mt-3 inline-flex items-center gap-1 text-sm text-blue-600 hover:text-blue-700">
						<PlusIcon class="w-4 h-4" />
						Add another subcategory
					</button>
				</div>

				<template #footer>
					<button @click="showModal = false" :disabled="isSaving" class="px-4 py-2 text-sm bg-gray-100 rounded-lg">
						Cancel
					</button>
					<button @click="saveItem" :disabled="!canSave"
						class="px-4 py-2 text-sm bg-blue-600 text-white rounded-lg disabled:opacity-50 disabled:cursor-not-allowed">
						{{ isSaving ? 'Saving...' : 'Save' }}
					</button>
				</template>
			</modal>
		</Teleport>
	</navigation>
</template>