<script setup>
import { ref, reactive, computed, onMounted, onUnmounted, watch } from "vue";
import axios from "axios";
import { Bars3Icon, PlusIcon, XMarkIcon, PencilSquareIcon, ChevronDownIcon } from '@heroicons/vue/24/solid';
import searchbox from '@/composables/searchbox.vue';
import pagination from "@/composables/pagination.vue";
import navigation from "@/components/layouts/navigation.vue";
import modal from "@/components/modal.vue";
import { useRole } from "@/composables/useRole";

// admin: everything. power user: view + add. user: view only.
const { isAdmin, canAdd } = useRole()
const canAddEnduse = computed(() => canAdd('enduse'))

// Table state
const enduses = ref([])
const search = ref('')
const page = ref(1)
const perPage = ref(10)
const total = ref(0)
const lastPage = ref(0)
const loading = ref(false)

// Sorting
const columns = [{ key: 'enduse_name', label: 'Enduse Name' }]
const sortBy = ref('')
const sortDir = ref('asc')
const colCount = computed(() => columns.length + (isAdmin.value ? 1 : 0))

const toggleSort = (key) => {
    if (sortBy.value === key) {
        sortDir.value = sortDir.value === 'asc' ? 'desc' : 'asc'
    } else {
        sortBy.value = key
        sortDir.value = 'asc'
    }
}

// Modal state
const isSaving = ref(false)
const showModal = ref(false)
const isEdit = ref(false)
const modalEnduse = reactive({ id: null, enduse_name: "" })
const errors = reactive({ enduse_name: "" })

// -------------------
// FETCH
// -------------------
let controller = null
let searchTimer = null

const fetchData = async () => {
    controller?.abort()
    const current = (controller = new AbortController())
    loading.value = true

    try {
        const { data } = await axios.get('/api/enduses', {
            params: {
                page: page.value,
                per_page: perPage.value,
                search: search.value.trim(),
                sort_by: sortBy.value,
                sort_dir: sortDir.value
            },
            signal: current.signal
        })

        enduses.value = data.data
        total.value = data.total
        lastPage.value = data.last_page

        if (page.value > data.last_page) page.value = data.last_page
    } catch (err) {
        if (axios.isCancel(err)) return
        console.error(err)
        enduses.value = []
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
// VALIDATION
// -------------------
const normalize = (str) => (str || '').trim().toLowerCase()

const enduseNameExists = (name, excludeId = null) =>
    enduses.value.some(enduse =>
        enduse.id !== excludeId && normalize(enduse.enduse_name) === normalize(name)
    )

watch(() => modalEnduse.enduse_name, (val) => {
    const name = (val || '').trim()
    errors.enduse_name = name && enduseNameExists(name, modalEnduse.id)
        ? 'This enduse name already exists.'
        : ''
})

const hasPermission = computed(() => (isEdit.value ? isAdmin.value : canAddEnduse.value))

const canSave = computed(() =>
    hasPermission.value &&
    !isSaving.value &&
    !!normalize(modalEnduse.enduse_name) &&
    !errors.enduse_name
)

// close the modal if the role changes while it is open
watch(hasPermission, (allowed) => {
    if (!allowed) showModal.value = false
})

// -------------------
// MODAL ACTIONS
// -------------------
const openAddModal = () => {
    if (!canAddEnduse.value) return
    isEdit.value = false
    Object.assign(modalEnduse, { id: null, enduse_name: "" })
    errors.enduse_name = ""
    showModal.value = true
}

const openEditModal = (enduse) => {
    if (!isAdmin.value) return
    isEdit.value = true
    Object.assign(modalEnduse, { id: enduse.id, enduse_name: enduse.enduse_name })
    errors.enduse_name = ""
    showModal.value = true
}

// -------------------
// SAVE
// -------------------
const saveEnduse = async () => {
    if (!canSave.value) return

    const payload = { enduse_name: modalEnduse.enduse_name.trim() }

    try {
        isSaving.value = true

        if (isEdit.value) {
            await axios.put(`/api/enduses/${modalEnduse.id}`, payload)
        } else {
            await axios.post('/api/enduses', payload)
        }

        await fetchData()
        showModal.value = false
    } catch (err) {
        if (err.response?.status === 422) {
            errors.enduse_name = err.response.data.errors?.enduse_name?.[0] || 'Invalid enduse name.'
        } else {
            console.error(err)
            alert(err.response?.data?.message || 'Failed to save enduse')
        }
    } finally {
        isSaving.value = false
    }
}
</script>

<template>
    <navigation>
        <section class="items-center justify-center py-8 fade-up">
            <div class="bg-white border border-white/20 rounded-2xl shadow-xl max-w-6xl mx-auto">
                <!-- Header -->
                <div class="px-6 py-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <h2 class="text-2xl font-bold text-gray-600">Enduse</h2>

                    <div class="flex flex-col sm:flex-row sm:items-center gap-3 w-full sm:w-auto">
                        <div class="flex-1 sm:flex-none w-full sm:w-96">
                            <searchbox v-model="search" />
                        </div>

                        <button v-if="canAddEnduse" @click="openAddModal"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg shadow hover:bg-blue-700 transition">
                            <PlusIcon class="w-4 h-4" />
                            Add Enduse
                        </button>
                    </div>
                </div>

                <div class="border-b">
                    <pagination :page="page" :per-page="perPage" :last-page="lastPage" :total="total"
                        @update:page="page = $event" @update:perPage="perPage = $event" />
                </div>

                <!-- Table -->
                <div :class="['overflow-x-auto transition-opacity', loading && enduses.length ? 'opacity-60' : '']">
                    <table class="min-w-full text-sm text-left">
                        <thead class="bg-gray-100 sticky top-0 z-10">
                            <tr class="text-gray-600 uppercase text-xs tracking-wide">
                                <th v-for="col in columns" :key="col.key" class="px-6 py-3"
                                    :aria-sort="sortBy === col.key ? (sortDir === 'asc' ? 'ascending' : 'descending') : 'none'">
                                    <button type="button" @click="toggleSort(col.key)"
                                        class="inline-flex items-center gap-1 uppercase font-bold hover:text-blue-600">
                                        {{ col.label }}
                                        <ChevronDownIcon :class="['w-3 h-3 transition',
                                            sortBy === col.key ? 'text-blue-600' : 'opacity-30',
                                            sortBy === col.key && sortDir === 'asc' ? 'rotate-180' : '']" />
                                    </button>
                                </th>
                                <th v-if="isAdmin" class="px-6 py-3 w-1">
                                    <div class="flex justify-center">
                                        <Bars3Icon class="size-4" />
                                    </div>
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr v-for="enduse in enduses" :key="enduse.id" class="transition hover:bg-gray-50">
                                <td class="px-6 py-2 font-medium text-gray-800">{{ enduse.enduse_name }}</td>
                                <td v-if="isAdmin" class="px-6 py-2 text-right">
                                    <button @click="openEditModal(enduse)" title="Edit"
                                        class="inline-flex items-center justify-center p-2 rounded-md text-blue-600 hover:bg-blue-50">
                                        <PencilSquareIcon class="w-4 h-4" />
                                    </button>
                                </td>
                            </tr>

                            <tr v-if="loading && !enduses.length">
                                <td :colspan="colCount" class="py-10 text-center text-gray-400">Loading...</td>
                            </tr>
                            <tr v-if="!loading && !enduses.length">
                                <td :colspan="colCount" class="py-10 text-center text-gray-500">No enduse found.</td>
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

        <modal v-model="showModal">
            <template #title>
                {{ isEdit ? 'Edit Enduse' : 'Add Enduse' }}
            </template>

            <template #close-icon>
                <XMarkIcon class="w-5 h-5" />
            </template>

            <div>
                <label class="text-sm font-medium">Enduse Name <span class="text-red-500">*</span></label>
                <input v-model="modalEnduse.enduse_name" @keyup.enter="saveEnduse"
                    :class="['mt-1 w-full border rounded-lg px-3 py-2 text-sm', errors.enduse_name ? 'input-error' : '']"
                    placeholder="Enter enduse name" />
                <span v-if="errors.enduse_name" class="text-red-500 text-xs">{{ errors.enduse_name }}</span>
            </div>

            <template #footer>
                <button @click="showModal = false" :disabled="isSaving"
                    class="px-4 py-2 text-sm bg-gray-100 rounded-lg">
                    Cancel
                </button>

                <button @click="saveEnduse" :disabled="!canSave"
                    class="px-4 py-2 text-sm bg-blue-600 text-white rounded-lg disabled:opacity-50 disabled:cursor-not-allowed">
                    {{ isSaving ? 'Saving...' : 'Save' }}
                </button>
            </template>
        </modal>
    </navigation>
</template>