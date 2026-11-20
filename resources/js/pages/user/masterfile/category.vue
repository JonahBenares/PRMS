<script setup>
import { ref, reactive, computed, watch, onMounted } from 'vue'
import axios from 'axios'

import { useTable } from '@/composables/useTable'
import searchbox from '@/composables/searchbox.vue'
import pagination from "@/composables/pagination.vue"
import navigation from "@/components/layouts/navigation.vue"
import modal from "@/components/modal.vue"

import { Bars3Icon, PencilSquareIcon, PlusIcon, XMarkIcon, ChevronRightIcon } from '@heroicons/vue/24/solid'

// -------------------
// TABLE
// -------------------
const {
    items: cat_list,
    search,
    page,
    perPage,
    total,
    lastPage,
    loading,
    fetchData
} = useTable('/api/categories')

onMounted(fetchData)

// -------------------
// MODAL STATE
// -------------------
const showModal = ref(false)
const isSaving = ref(false)
const isEdit = ref(false)
const isSub = ref(false)

const parentCategory = ref(null)

// Category add/edit
const modalCategory = reactive({
    id: null,
    category_name: ''
})
const categoryError = ref('')

// Subcategories created alongside a brand-new category (optional)
const categorySubRows = ref([
    { sub_cat_name: '', error: '' }
])

// Subcategory EDIT (single item)
const modalSubCategory = reactive({
    id: null,
    sub_cat_name: ''
})
const subCategoryError = ref('')

// Subcategory ADD (multiple rows, launched from the "+" on an existing category)
const subCategoryRows = ref([
    { sub_cat_name: '', error: '' }
])

// -------------------
// HELPERS
// -------------------
const normalize = (str) => (str || '').trim().toLowerCase()

const categoryExists = (name, excludeId = null) => {
    return cat_list.value.some(cat =>
        cat.id !== excludeId && normalize(cat.category_name) === normalize(name)
    )
}

const subCategoryExists = (name, categoryId, excludeId = null) => {
    const category = cat_list.value.find(cat => cat.id === categoryId)
    if (!category) return false

    return (category.subcategories || []).some(sub =>
        sub.id !== excludeId && normalize(sub.sub_cat_name) === normalize(name)
    )
}

// Marks duplicate-within-the-list rows (case-insensitive), used for both
// the "new category + subcategories" rows and the "add subcategories" rows.
// existsCheck receives a trimmed name and should return true if it already
// exists elsewhere (e.g. in the DB); pass null to skip that check.
const validateRows = (rows, existsCheck = null) => {
    const counts = {}

    rows.forEach(row => {
        const key = normalize(row.sub_cat_name)
        if (!key) return
        counts[key] = (counts[key] || 0) + 1
    })

    rows.forEach(row => {
        const name = row.sub_cat_name.trim()

        if (!name) {
            row.error = ''
            return
        }

        const key = normalize(name)

        if (counts[key] > 1) {
            row.error = 'Duplicate name entered.'
        } else if (existsCheck && existsCheck(name)) {
            row.error = 'This subcategory name already exists.'
        } else {
            row.error = ''
        }
    })
}

const validateCategorySubRows = () => validateRows(categorySubRows.value)

const validateSubCategoryRows = () => validateRows(
    subCategoryRows.value,
    (name) => subCategoryExists(name, parentCategory.value?.id)
)

// -------------------
// REAL-TIME VALIDATION (category / single subcategory)
// -------------------
watch(() => modalCategory.category_name, (val) => {
    const name = (val || '').trim()
    categoryError.value = !name
        ? ''
        : (categoryExists(name, modalCategory.id) ? 'This category name already exists.' : '')
})

watch(() => modalSubCategory.sub_cat_name, (val) => {
    const name = (val || '').trim()
    subCategoryError.value = !name
        ? ''
        : (subCategoryExists(name, parentCategory.value?.id, modalSubCategory.id)
            ? 'This subcategory name already exists.'
            : '')
})

// -------------------
// CAN-SAVE (drives the disabled state of the Save button in real time)
// -------------------
const canSave = computed(() => {
    if (isSaving.value) return false

    // Add Category (+ optional subcategories created together)
    if (!isSub.value && !isEdit.value) {
        const name = modalCategory.category_name.trim()
        if (!name || categoryError.value) return false
        return !categorySubRows.value.some(row => row.error)
    }

    // Edit Category
    if (!isSub.value && isEdit.value) {
        const name = modalCategory.category_name.trim()
        return !!name && !categoryError.value
    }

    // Edit Subcategory (single)
    if (isSub.value && isEdit.value) {
        const name = modalSubCategory.sub_cat_name.trim()
        return !!name && !subCategoryError.value
    }

    // Add Subcategory (multiple, standalone)
    const hasAtLeastOneName = subCategoryRows.value.some(row => row.sub_cat_name.trim())
    const noErrors = subCategoryRows.value.every(row => !row.error)
    return hasAtLeastOneName && noErrors
})

// -------------------
// MODAL ACTIONS
// -------------------
const openAddModal = (parent = null) => {
    isEdit.value = false
    isSub.value = !!parent
    parentCategory.value = parent

    if (isSub.value) {
        subCategoryRows.value = [{ sub_cat_name: '', error: '' }]
    } else {
        modalCategory.id = null
        modalCategory.category_name = ''
        categoryError.value = ''
        categorySubRows.value = [{ sub_cat_name: '', error: '' }]
    }

    showModal.value = true
}

const openEditModal = (item, sub = false, parent = null) => {
    isEdit.value = true
    isSub.value = sub

    if (sub) {
        parentCategory.value = parent
        modalSubCategory.id = item.id
        modalSubCategory.sub_cat_name = item.sub_cat_name
        subCategoryError.value = ''
    } else {
        parentCategory.value = null
        modalCategory.id = item.id
        modalCategory.category_name = item.category_name
        categoryError.value = ''
    }

    showModal.value = true
}

const addCategorySubRow = () => {
    categorySubRows.value.push({ sub_cat_name: '', error: '' })
    validateCategorySubRows()
}

const removeCategorySubRow = (index) => {
    if (categorySubRows.value.length > 1) {
        categorySubRows.value.splice(index, 1)
        validateCategorySubRows()
    }
}

const addSubCategoryRow = () => {
    subCategoryRows.value.push({ sub_cat_name: '', error: '' })
    validateSubCategoryRows()
}

const removeSubCategoryRow = (index) => {
    if (subCategoryRows.value.length > 1) {
        subCategoryRows.value.splice(index, 1)
        validateSubCategoryRows()
    }
}

// -------------------
// SAVE: CATEGORY (+ optional subcategories on add)
// -------------------
const saveCategory = async () => {
    categoryError.value = ''
    const category_name = modalCategory.category_name.trim()

    if (!category_name) {
        categoryError.value = 'Category name is required.'
        return
    }

    if (categoryExists(category_name, modalCategory.id)) {
        categoryError.value = 'This category name already exists.'
        return
    }

    const subNames = isEdit.value
        ? []
        : categorySubRows.value.map(row => row.sub_cat_name.trim()).filter(Boolean)

    if (!isEdit.value) {
        validateCategorySubRows()
        if (categorySubRows.value.some(row => row.error)) return
    }

    try {
        isSaving.value = true

        if (isEdit.value) {
            await axios.put(`/api/update_category/${modalCategory.id}`, { category_name })
            await fetchData()
            showModal.value = false
        } else {
            const res = await axios.post('/api/new_category', { category_name })
            const newCategoryId = res.data.id

            if (subNames.length) {
                await axios.post('/api/new_subcategory', {
                    category_id: newCategoryId,
                    sub_cat_name: subNames
                })
            }

            await fetchData()
            showModal.value = false
        }

    } catch (err) {
        if (err.response?.status === 422) {
            const errs = err.response.data.errors

            if (errs?.category_name) {
                categoryError.value = errs.category_name[0]
            }

            if (Array.isArray(errs?.sub_cat_name)) {
                errs.sub_cat_name.forEach((msg, i) => {
                    if (msg && categorySubRows.value[i]) {
                        categorySubRows.value[i].error = msg
                    }
                })
            }

            // Category already exists on the server but our local list hasn't
            // caught up yet (race condition) - refresh so the real-time check
            // sees it on the next attempt.
            if (!errs?.category_name && !errs?.sub_cat_name) {
                await fetchData()
            }
        } else {
            console.error(err)
        }
    } finally {
        isSaving.value = false
    }
}

// -------------------
// SAVE: SUBCATEGORY (EDIT - single)
// -------------------
const saveSubCategoryEdit = async () => {
    subCategoryError.value = ''
    const sub_cat_name = modalSubCategory.sub_cat_name.trim()

    if (!sub_cat_name) {
        subCategoryError.value = 'Subcategory name is required.'
        return
    }

    if (subCategoryExists(sub_cat_name, parentCategory.value?.id, modalSubCategory.id)) {
        subCategoryError.value = 'This subcategory name already exists.'
        return
    }

    try {
        isSaving.value = true

        await axios.put(`/api/update_subcategory/${modalSubCategory.id}`, { sub_cat_name })

        await fetchData()
        showModal.value = false

    } catch (err) {
        if (err.response?.status === 422) {
            subCategoryError.value = err.response.data.errors?.sub_cat_name?.[0]
                ?? 'This subcategory name already exists.'
        } else {
            console.error(err)
        }
    } finally {
        isSaving.value = false
    }
}

const filledCategorySubCount = computed(() =>
    categorySubRows.value.filter(r => r.sub_cat_name.trim()).length
)
const filledSubCategoryCount = computed(() =>
    subCategoryRows.value.filter(r => r.sub_cat_name.trim()).length
)

// -------------------
// SAVE: SUBCATEGORY (ADD - multiple)
// -------------------
const saveSubCategoriesBulk = async () => {
    validateSubCategoryRows()

    let hasError = subCategoryRows.value.some(row => row.error)

    subCategoryRows.value.forEach(row => {
        if (!row.sub_cat_name.trim() && !row.error) {
            row.error = 'Subcategory name is required.'
            hasError = true
        }
    })

    if (hasError) return

    try {
        isSaving.value = true

        const sub_cat_name = subCategoryRows.value.map(row => row.sub_cat_name.trim())

        await axios.post('/api/new_subcategory', {
            category_id: parentCategory.value.id,
            sub_cat_name
        })

        await fetchData()
        showModal.value = false

    } catch (err) {
        if (err.response?.status === 422) {
            const serverErrors = err.response.data.errors?.sub_cat_name

            if (Array.isArray(serverErrors)) {
                serverErrors.forEach((msg, i) => {
                    if (msg && subCategoryRows.value[i]) {
                        subCategoryRows.value[i].error = msg
                    }
                })
            }
        } else {
            console.error(err)
        }
    } finally {
        isSaving.value = false
    }
}

// -------------------
// SAVE: DISPATCH
// -------------------
const saveItem = async () => {
    if (isSaving.value || !canSave.value) return

    if (!isSub.value) {
        await saveCategory()
    } else if (isEdit.value) {
        await saveSubCategoryEdit()
    } else {
        await saveSubCategoriesBulk()
    }
}

// -------------------
// COLLAPSIBLE SUBCATEGORIES
// -------------------

// Set of expanded category IDs
const expanded = ref(new Set())

const isExpanded = (id) => expanded.value.has(id)

const toggle = (id) => {
    const next = new Set(expanded.value)
    next.has(id) ? next.delete(id) : next.add(id)
    expanded.value = next // reassign so reactivity triggers
}

// Only categories that actually have subcategories can be expanded
const expandableIds = computed(() =>
    cat_list.value.filter(cat => cat.subcategories?.length).map(cat => cat.id)
)

const allExpanded = computed(() =>
    expandableIds.value.length > 0 &&
    expandableIds.value.every(id => expanded.value.has(id))
)

const expandAll = () => {
    expanded.value = new Set(expandableIds.value)
}

const collapseAll = () => {
    expanded.value = new Set()
}

const toggleAll = () => (allExpanded.value ? collapseAll() : expandAll())
</script>

<template>
	<navigation>
		<section class="items-center justify-center py-8 fade-up">
			<div class="bg-white border border-white/20 rounded-2xl shadow-xl max-w-6xl mx-auto">
				<!-- Header -->
				<div class="px-6 py-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">

					<div class="flex flex-col gap-1">
						<h2 class="text-2xl font-bold text-gray-600">Categories</h2>
					</div>

					<div class="flex flex-col sm:flex-row sm:items-center gap-3 w-full sm:w-auto">

						<div class="flex-1 sm:flex-none w-full sm:w-96">
							<searchbox v-model="search" />
						</div>

						<button
						@click="openAddModal()"
						class="w-full sm:w-auto inline-flex items-center justify-center gap-2
							px-4 py-2 bg-blue-600 text-white text-sm font-medium
							rounded-lg shadow hover:bg-blue-700 transition">
							<PlusIcon class="w-4 h-4"/>
							Add Category
						</button>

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
				<div class="overflow-hidden">
					<!-- Toolbar -->
					<div class="flex justify-end px-6 py-2 text-xs">
						<button
							@click="toggleAll"
							:disabled="!expandableIds.length"
							class="text-blue-600 hover:underline disabled:opacity-40 disabled:no-underline disabled:cursor-default"
						>
							{{ allExpanded ? 'Collapse all' : 'Expand all' }}
						</button>
					</div>

					<table class="min-w-full text-sm text-left">
						<thead class="bg-gray-100 sticky top-0 z-10">
							<tr class="text-gray-600 uppercase text-xs tracking-wide">
							<th class="px-6 py-3">Name</th>
							<th class="px-6 py-3 w-1">
								<div class="flex justify-center">
									<Bars3Icon class="size-4"/>
								</div>
							</th>
							</tr>
						</thead>

						<tbody class="divide-y">
							<template v-for="category in cat_list" :key="category.id">
								<!-- Category -->
								<tr
									class="font-medium transition-colors"
									:class="category.subcategories?.length ? 'cursor-pointer hover:bg-gray-50' : ''"
									@click="category.subcategories?.length && toggle(category.id)"
								>
									<td class="px-6 py-2 text-gray-800">
										<div class="flex items-center gap-2">
											<!-- Chevron is just an indicator; the row handles the click -->
											<span
												class="p-1 text-gray-500"
												:class="{ 'opacity-30': !category.subcategories?.length }"
											>
												<ChevronRightIcon
													class="w-4 h-4 transition-transform duration-200"
													:class="{ 'rotate-90': isExpanded(category.id) }"
												/>
											</span>

											<span>{{ category.category_name }}</span>

											<span
												v-if="category.subcategories?.length"
												class="text-xs font-normal text-blue-600 bg-blue-50 rounded-full px-2 py-0.5"
											>
												{{ category.subcategories.length }}
												{{ category.subcategories.length === 1 ? 'subcategory' : 'subcategories' }}
											</span>
										</div>
									</td>

									<td class="px-6 py-2 text-right">
										<div class="flex justify-end gap-1">

										<button
										@click.stop="openEditModal(category)"
										class="p-2 rounded-md text-blue-600 hover:bg-blue-50"
										title="Edit">
										<PencilSquareIcon class="w-4 h-4"/>
										</button>

										<button
										@click.stop="openAddModal(category)"
										class="p-2 rounded-md text-green-600 hover:bg-green-50"
										title="Add subcategory">
										<PlusIcon class="w-4 h-4"/>
										</button>

										</div>
									</td>
								</tr>

								<!-- Subcategories (only when expanded) -->
								<template v-if="isExpanded(category.id)">
									<tr
										v-for="sub in category.subcategories"
										:key="sub.id"
										class="bg-gray-50/50 hover:bg-gray-50 text-gray-600"
									>
										<td class="py-2 pl-14 pr-6">
											<div class="border-l-2 border-blue-100 pl-4">
												{{ sub.sub_cat_name }}
											</div>
										</td>
										<td class="px-6 py-2 text-right align-middle">
											<button
											@click="openEditModal(sub, true, category)"
											class="p-2 rounded-md text-blue-500 hover:bg-blue-50"
											title="Edit subcategory">
											<PencilSquareIcon class="w-4 h-4"/>
											</button>
										</td>
									</tr>
								</template>
							</template>

							<tr v-if="!loading && cat_list.length === 0">
								<td colspan="2" class="py-10 text-center text-gray-500">
									No categories found.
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

		<!-- MODAL (teleported to <body> so the navigation can't overlap it) -->
		<Teleport to="body">
		<modal v-model="showModal">

			<template #title>
			{{ isEdit
			? `Edit ${isSub ? 'Subcategory' : 'Category'}`
			: `Add ${isSub ? 'Subcategory' : 'Category'}`
			}}
			</template>

			<template #close-icon>
			<XMarkIcon class="w-5 h-5"/>
			</template>

			<!-- Parent category (read-only, shown for subcategory modals) -->
			<div v-if="isSub">
				<label class="text-sm font-medium">Category</label>
				<input
				type="text"
				:value="parentCategory?.category_name"
				class="mt-1 mb-4 w-full border rounded-lg px-3 py-2 text-sm bg-gray-100 cursor-not-allowed"
				readonly
				/>
			</div>

			<!-- CATEGORY: add (name + optional subcategories created together) -->
			<div v-if="!isSub && !isEdit">
				<label class="text-sm font-medium">Category Name <span class="text-red-500">*</span></label>
				<input
				v-model="modalCategory.category_name"
				:class="['mt-1 w-full border rounded-lg px-3 py-2 text-sm', categoryError ? 'input-error' : '']"
				placeholder="Enter category name"
				/>
				<span v-if="categoryError" class="text-red-500 text-xs">
				{{ categoryError }}
				</span>

				<div class="mt-4">
					<label class="text-sm font-medium">
						Subcategories (optional)
						<span class="text-xs font-normal text-gray-500">({{ categorySubRows.length }})</span>
					</label>

					<div
					v-for="(row, index) in categorySubRows"
					:key="index"
					class="mt-2">
						<div class="flex items-center gap-2">
							<input
							v-model="row.sub_cat_name"
							@input="validateCategorySubRows"
							:class="['w-full border rounded-lg px-3 py-2 text-sm', row.error ? 'input-error' : '']"
							placeholder="Enter subcategory name"
							/>
							<button
							v-if="categorySubRows.length > 1"
							@click="removeCategorySubRow(index)"
							type="button"
							class="p-2 rounded-md text-red-500 hover:bg-red-50 shrink-0">
							<XMarkIcon class="w-4 h-4"/>
							</button>
						</div>
						<span v-if="row.error" class="text-red-500 text-xs">
						{{ row.error }}
						</span>
					</div>

					<button
					@click="addCategorySubRow"
					type="button"
					class="mt-3 inline-flex items-center gap-1 text-sm text-blue-600 hover:text-blue-700">
					<PlusIcon class="w-4 h-4"/>
					Add subcategory
					</button>
				</div>
			</div>

			<!-- CATEGORY: edit (name only) -->
			<div v-else-if="!isSub && isEdit">
				<label class="text-sm font-medium">Category Name <span class="text-red-500">*</span></label>
				<input
				v-model="modalCategory.category_name"
				:class="['mt-1 w-full border rounded-lg px-3 py-2 text-sm', categoryError ? 'input-error' : '']"
				placeholder="Enter category name"
				/>
				<span v-if="categoryError" class="text-red-500 text-xs">
				{{ categoryError }}
				</span>
			</div>

			<!-- SUBCATEGORY: edit (single) -->
			<div v-else-if="isEdit">
				<label class="text-sm font-medium">Subcategory Name</label>
				<input
				v-model="modalSubCategory.sub_cat_name"
				:class="['mt-1 w-full border rounded-lg px-3 py-2 text-sm', subCategoryError ? 'input-error' : '']"
				placeholder="Enter subcategory name"
				/>
				<span v-if="subCategoryError" class="text-red-500 text-xs">
				{{ subCategoryError }}
				</span>
			</div>

			<!-- SUBCATEGORY: add (multiple) -->
			<div v-else>
				<label class="text-sm font-medium">
					Subcategory Name(s)
					<span class="text-red-500">*</span>
					<span class="text-xs font-normal text-gray-500">({{ subCategoryRows.length }})</span>
				</label>

				<div
				v-for="(row, index) in subCategoryRows"
				:key="index"
				class="mt-2">
					<div class="flex items-center gap-2">
						<input
						v-model="row.sub_cat_name"
						@input="validateSubCategoryRows"
						:class="['w-full border rounded-lg px-3 py-2 text-sm', row.error ? 'input-error' : '']"
						placeholder="Enter subcategory name"
						/>
						<button
						v-if="subCategoryRows.length > 1"
						@click="removeSubCategoryRow(index)"
						type="button"
						class="p-2 rounded-md text-red-500 hover:bg-red-50 shrink-0">
						<XMarkIcon class="w-4 h-4"/>
						</button>
					</div>
					<span v-if="row.error" class="text-red-500 text-xs">
					{{ row.error }}
					</span>
				</div>

				<button
				@click="addSubCategoryRow"
				type="button"
				class="mt-3 inline-flex items-center gap-1 text-sm text-blue-600 hover:text-blue-700">
				<PlusIcon class="w-4 h-4"/>
				Add another subcategory
				</button>
			</div>

			<template #footer>

			<button
			@click="showModal=false"
			class="px-4 py-2 text-sm bg-gray-100 rounded-lg"
			:disabled="isSaving">
			Cancel
			</button>

			<button
			@click="saveItem"
			class="px-4 py-2 text-sm bg-blue-600 text-white rounded-lg disabled:opacity-50 disabled:cursor-not-allowed"
			:disabled="isSaving || !canSave">
			{{ isSaving ? 'Saving...' : 'Save' }}
			</button>

			</template>

		</modal>
		</Teleport>
	</navigation>
</template>