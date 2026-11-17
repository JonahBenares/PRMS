<script setup>
import { ref, reactive, computed, watch, onMounted, nextTick } from 'vue'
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
    items: companies,
    search,
    page,
    perPage,
    total,
    lastPage,
    loading,
    fetchData
} = useTable('/api/companies')

onMounted(fetchData)

// -------------------
// MODAL STATE
// -------------------
const showModal = ref(false)
const isSaving = ref(false)
const isEdit = ref(false)
const isSub = ref(false) // true = location modal, false = company modal

const parentCompany = ref(null)

// Set once a new company has been created, so a retry (after a failed
// location) doesn't try to create the same company again
const createdCompanyId = ref(null)

const logoPreview = ref(null)

// Scrollable list of location rows (used to scroll to the newest row)
const locationListEl = ref(null)

// Company add/edit
const modalCompany = reactive({
    id: null,
    company_name: '',
    company_code: '',
    company_logo: null
})
const companyErrors = reactive({
    company_name: '',
    company_code: '',
    company_logo: ''
})

// Location EDIT (single)
const modalLocation = reactive({
    id: null,
    location: '',
    address: '',
    telephone: '',
    telefax: ''
})
const locationErrors = reactive({
    location: '',
    address: ''
})

// Location ADD (multiple rows): used when adding a new company
// and when adding locations to an existing company
const newLocationRow = () => ({
    location: '',
    address: '',
    telephone: '',
    telefax: '',
    errors: { location: '', address: '' }
})
const locationRows = ref([newLocationRow()])

// -------------------
// HELPERS
// -------------------
const normalize = (str) => (str || '').trim().toLowerCase()

const companyNameExists = (name, excludeId = null) =>
    companies.value.some(company =>
        company.id !== excludeId && normalize(company.company_name) === normalize(name)
    )

const companyCodeExists = (code, excludeId = null) =>
    companies.value.some(company =>
        company.id !== excludeId && normalize(company.company_code) === normalize(code)
    )

const locationExists = (name, companyId, excludeId = null) => {
    const company = companies.value.find(c => c.id === companyId)
    if (!company) return false

    return (company.companylocation || []).some(loc =>
        loc.id !== excludeId && normalize(loc.location) === normalize(name)
    )
}

// Flags duplicate location names within the rows, and against the parent
// company's existing locations when adding to an existing company
const validateLocationRows = () => {
    const rows = locationRows.value
    const counts = {}

    rows.forEach(row => {
        const key = normalize(row.location)
        if (!key) return
        counts[key] = (counts[key] || 0) + 1
    })

    rows.forEach(row => {
        const name = row.location.trim()
        row.errors.address = ''

        if (!name) {
            row.errors.location = ''
            return
        }

        if (counts[normalize(name)] > 1) {
            row.errors.location = 'Duplicate location name entered.'
        } else if (parentCompany.value && locationExists(name, parentCompany.value.id)) {
            row.errors.location = 'This location name already exists.'
        } else {
            row.errors.location = ''
        }
    })
}

// Runs the duplicate check, then the required checks. Returns true if invalid.
const hasLocationRowErrors = () => {
    validateLocationRows()

    locationRows.value.forEach(row => {
        if (!row.location.trim()) row.errors.location = 'Location name is required.'
        if (!row.address.trim()) row.errors.address = 'Address is required.'
    })

    return locationRows.value.length === 0
        || locationRows.value.some(row => row.errors.location || row.errors.address)
}

const rowsComplete = (rows) =>
    rows.length > 0 && rows.every(row =>
        row.location.trim() && row.address.trim() && !row.errors.location && !row.errors.address
    )

const clearCompanyErrors = () => {
    Object.assign(companyErrors, { company_name: '', company_code: '', company_logo: '' })
}

// -------------------
// REAL-TIME VALIDATION
// -------------------
watch(() => modalCompany.company_name, (val) => {
    const name = (val || '').trim()
    companyErrors.company_name = !name
        ? ''
        : (companyNameExists(name, modalCompany.id) ? 'This company name already exists.' : '')
})

watch(() => modalCompany.company_code, (val) => {
    const code = (val || '').trim()
    companyErrors.company_code = !code
        ? ''
        : (companyCodeExists(code, modalCompany.id) ? 'This company code already exists.' : '')
})

watch(() => modalLocation.location, (val) => {
    const name = (val || '').trim()
    locationErrors.location = !name
        ? ''
        : (locationExists(name, parentCompany.value?.id, modalLocation.id)
            ? 'This location name already exists.'
            : '')
})

// -------------------
// CAN-SAVE (drives the Save button's disabled state in real time)
// -------------------
const canSave = computed(() => {
    if (isSaving.value) return false

    // Company (add / edit)
    if (!isSub.value) {
        const companyOk =
            !!modalCompany.company_name.trim() &&
            !!modalCompany.company_code.trim() &&
            !!modalCompany.company_logo &&
            !companyErrors.company_name &&
            !companyErrors.company_code

        if (isEdit.value) return companyOk

        // Add company: also needs at least one complete location
        return companyOk && rowsComplete(locationRows.value)
    }

    // Edit location (single)
    if (isEdit.value) {
        return !!modalLocation.location.trim() &&
            !!modalLocation.address.trim() &&
            !locationErrors.location
    }

    // Add locations (multiple)
    return rowsComplete(locationRows.value)
})

// -------------------
// LOGO UPLOAD
// -------------------
const handleLogoUpload = (e) => {
    const file = e.target.files[0]
    if (!file) return

    modalCompany.company_logo = file
    logoPreview.value = URL.createObjectURL(file)
    companyErrors.company_logo = ''
}

// -------------------
// MODAL ACTIONS
// -------------------
const openAddModal = (parent = null) => {
    isEdit.value = false
    isSub.value = !!parent
    parentCompany.value = parent
    createdCompanyId.value = null
    locationRows.value = [newLocationRow()]

    if (!isSub.value) {
        Object.assign(modalCompany, { id: null, company_name: '', company_code: '', company_logo: null })
        logoPreview.value = null
        clearCompanyErrors()
    }

    showModal.value = true
}

const openEditModal = (item, sub = false, parent = null) => {
    isEdit.value = true
    isSub.value = sub
    createdCompanyId.value = null

    if (sub) {
        parentCompany.value = parent
        Object.assign(modalLocation, {
            id: item.id,
            location: item.location || '',
            address: item.address || '',
            telephone: item.telephone || '',
            telefax: item.telefax || ''
        })
        Object.assign(locationErrors, { location: '', address: '' })
    } else {
        parentCompany.value = null
        Object.assign(modalCompany, {
            id: item.id,
            company_name: item.company_name || '',
            company_code: item.company_code || '',
            company_logo: item.company_logo || null
        })
        logoPreview.value = item.company_logo ? `/storage/logos/${item.company_logo}` : null
        clearCompanyErrors()
    }

    showModal.value = true
}

const addLocationRow = async () => {
    locationRows.value.push(newLocationRow())
    validateLocationRows()

    // Scroll the list down to the newly added row
    await nextTick()
    locationListEl.value?.scrollTo({ top: locationListEl.value.scrollHeight, behavior: 'smooth' })
}

const removeLocationRow = (index) => {
    if (locationRows.value.length > 1) {
        locationRows.value.splice(index, 1)
        validateLocationRows()
    }
}

// -------------------
// SAVE: LOCATION ROWS (shared by "add company" and "add locations")
// Saves one row at a time and removes each saved row from the list, so a
// retry after a failure only sends what's left. Returns true if all saved.
// -------------------
const saveLocationRows = async (companyId) => {
    for (const row of [...locationRows.value]) {
        try {
            await axios.post('/api/company_locations', {
                company_id: companyId,
                location: row.location.trim(),
                address: row.address.trim(),
                telephone: row.telephone.trim(),
                telefax: row.telefax.trim()
            })

            locationRows.value = locationRows.value.filter(r => r !== row)
        } catch (err) {
            if (err.response?.status === 422) {
                const errs = err.response.data.errors || {}
                if (errs.location) row.errors.location = errs.location[0]
                if (errs.address) row.errors.address = errs.address[0]
            } else {
                console.error(err)
            }
            return false
        }
    }

    return true
}

// -------------------
// SAVE: COMPANY (+ locations on add)
// -------------------
const saveCompany = async () => {
    clearCompanyErrors()

    const company_name = modalCompany.company_name.trim()
    const company_code = modalCompany.company_code.trim()

    if (!company_name) companyErrors.company_name = 'Company name is required.'
    if (!company_code) companyErrors.company_code = 'Company code is required.'
    if (!modalCompany.company_logo) companyErrors.company_logo = 'Company logo is required.'

    // Skip the duplicate check if this save already created the company
    if (!createdCompanyId.value) {
        if (company_name && companyNameExists(company_name, modalCompany.id)) {
            companyErrors.company_name = 'This company name already exists.'
        }
        if (company_code && companyCodeExists(company_code, modalCompany.id)) {
            companyErrors.company_code = 'This company code already exists.'
        }
    }

    const rowsInvalid = !isEdit.value && hasLocationRowErrors()

    if (companyErrors.company_name || companyErrors.company_code || companyErrors.company_logo || rowsInvalid) return

    try {
        isSaving.value = true

        const formData = new FormData()
        formData.append('company_name', company_name)
        formData.append('company_code', company_code)

        if (modalCompany.company_logo instanceof File) {
            formData.append('company_logo', modalCompany.company_logo)
        }

        const headers = { 'Content-Type': 'multipart/form-data' }

        if (isEdit.value) {
            await axios.post(`/api/companies/${modalCompany.id}?_method=PUT`, formData, { headers })
        } else {
            let companyId = createdCompanyId.value

            if (!companyId) {
                const res = await axios.post('/api/companies', formData, { headers })
                companyId = res.data.id ?? res.data.data?.id
                createdCompanyId.value = companyId
            }

            const allSaved = await saveLocationRows(companyId)

            if (!allSaved) {
                await fetchData()
                return
            }
        }

        await fetchData()
        showModal.value = false
    } catch (err) {
        if (err.response?.status === 422) {
            const errs = err.response.data.errors || {}

            Object.keys(errs).forEach(key => {
                if (key in companyErrors) companyErrors[key] = errs[key][0] // first message only
            })

            // Server says duplicate but local list was stale -> refresh
            if (!Object.keys(errs).length) await fetchData()
        } else {
            console.error(err)
        }
    } finally {
        isSaving.value = false
    }
}

// -------------------
// SAVE: LOCATION (EDIT - single)
// -------------------
const saveLocationEdit = async () => {
    Object.assign(locationErrors, { location: '', address: '' })

    const location = modalLocation.location.trim()
    const address = modalLocation.address.trim()

    if (!location) locationErrors.location = 'Location name is required.'
    if (!address) locationErrors.address = 'Address is required.'

    if (location && locationExists(location, parentCompany.value?.id, modalLocation.id)) {
        locationErrors.location = 'This location name already exists.'
    }

    if (locationErrors.location || locationErrors.address) return

    try {
        isSaving.value = true

        await axios.put(`/api/company_locations/${modalLocation.id}`, {
            company_id: parentCompany.value.id,
            location,
            address,
            telephone: modalLocation.telephone.trim(),
            telefax: modalLocation.telefax.trim()
        })

        await fetchData()
        showModal.value = false
    } catch (err) {
        if (err.response?.status === 422) {
            const errs = err.response.data.errors || {}

            Object.keys(errs).forEach(key => {
                if (key in locationErrors) locationErrors[key] = errs[key][0]
            })
        } else {
            console.error(err)
        }
    } finally {
        isSaving.value = false
    }
}

// -------------------
// SAVE: LOCATIONS (ADD - multiple, to an existing company)
// -------------------
const saveLocationsBulk = async () => {
    if (hasLocationRowErrors()) return

    try {
        isSaving.value = true

        const allSaved = await saveLocationRows(parentCompany.value.id)

        await fetchData()
        if (allSaved) showModal.value = false
    } finally {
        isSaving.value = false
    }
}

// -------------------
// SAVE: DISPATCH
// -------------------
const handleSave = async () => {
    if (isSaving.value || !canSave.value) return

    if (!isSub.value) {
        await saveCompany()
    } else if (isEdit.value) {
        await saveLocationEdit()
    } else {
        await saveLocationsBulk()
    }
}

// -------------------
// COLLAPSIBLE LOCATIONS
// -------------------

// Set of expanded company IDs
const expanded = ref(new Set())

const isExpanded = (id) => expanded.value.has(id)

const toggle = (id) => {
    const next = new Set(expanded.value)
    next.has(id) ? next.delete(id) : next.add(id)
    expanded.value = next // reassign so reactivity triggers
}

// Only companies that actually have locations can be expanded
const expandableIds = computed(() =>
    companies.value.filter(c => c.companylocation?.length).map(c => c.id)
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

const DEFAULT_LOGO = '/storage/logos/default-logo.jpg'

const onLogoError = (e) => {
    e.target.onerror = null // prevents an error loop if the default is also missing
    e.target.src = DEFAULT_LOGO
}
</script>

<template>
    <navigation>
        <section class="items-center justify-center py-8 fade-up">
            <div class="bg-white border border-white/20 rounded-2xl shadow-xl max-w-6xl mx-auto">
                <!-- HEADER -->
                <div class="px-6 py-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div class="flex flex-col gap-1">
                        <h2 class="text-2xl font-bold text-gray-600">Companies</h2>
                    </div>

                    <div class="flex flex-col sm:flex-row sm:items-center gap-3 w-full sm:w-auto">
                        <div class="flex-1 sm:flex-none w-full sm:w-96">
                            <searchbox v-model="search" />
                        </div>

                        <button
                            @click="openAddModal()"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-2
                                   px-4 py-2 bg-blue-600 text-white text-sm font-medium
                                   rounded-lg shadow hover:bg-blue-700 transition"
                        >
                            <PlusIcon class="w-4 h-4" />
                            Add Company
                        </button>
                    </div>
                </div>

                <!-- TOP PAGINATION -->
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

                <!-- TABLE -->
                <div class="overflow-hidden">
                <!-- Optional toolbar -->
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
                        <th class="px-6 py-3">Company</th>
                        <th class="px-6 py-3">Code</th>
                        <th class="px-6 py-3">Logo</th>
                        <th class="px-6 py-3 w-1">
                        <div class="flex justify-center">
                            <Bars3Icon class="size-4" />
                        </div>
                        </th>
                    </tr>
                    </thead>

                    <tbody class="divide-y">
                    <template v-for="company in companies" :key="company.id">
                    <!-- COMPANY -->
                    <tr
                        class="font-medium transition-colors"
                        :class="company.companylocation?.length ? 'cursor-pointer hover:bg-gray-50' : ''"
                        @click="company.companylocation?.length && toggle(company.id)"
                    >
                        <td class="px-6 py-2 text-gray-800">
                            <div class="flex items-center gap-2">
                                <!-- Chevron is now just an indicator; the row handles the click -->
                                <span
                                    class="p-1 text-gray-500"
                                    :class="{ 'opacity-30': !company.companylocation?.length }"
                                >
                                    <ChevronRightIcon
                                        class="w-4 h-4 transition-transform duration-200"
                                        :class="{ 'rotate-90': isExpanded(company.id) }"
                                    />
                                </span>

                                <span>{{ company.company_name }}</span>

                                <span
                                    v-if="company.companylocation?.length"
                                    class="text-xs font-normal text-blue-600 bg-blue-50 rounded-full px-2 py-0.5"
                                >
                                    {{ company.companylocation.length }}
                                    {{ company.companylocation.length === 1 ? 'location' : 'locations' }}
                                </span>
                            </div>
                        </td>
                        <td class="px-6 py-2 text-gray-600">{{ company.company_code }}</td>
                        <td class="px-6 py-2">
                            <img
                                :src="company.company_logo
                                    ? `/storage/logos/${company.company_logo}`
                                    : DEFAULT_LOGO"
                                @error="onLogoError"
                                class="h-10 w-10 object-cover rounded"
                                alt="Company logo"
                            />
                        </td>
                        <td class="px-6 py-2 text-right">
                            <div class="flex justify-end gap-1">
                                <button
                                    @click.stop="openEditModal(company)"
                                    class="p-2 rounded-md text-blue-600 hover:bg-blue-50"
                                    title="Edit"
                                >
                                    <PencilSquareIcon class="w-4 h-4" />
                                </button>

                                <button
                                    @click.stop="openAddModal(company)"
                                    class="p-2 rounded-md text-green-600 hover:bg-green-50"
                                    title="Add location"
                                >
                                    <PlusIcon class="w-4 h-4" />
                                </button>
                            </div>
                        </td>
                    </tr>
                        <!-- LOCATIONS (only when expanded) -->
                        <template v-if="isExpanded(company.id)">
                            <tr
                                v-for="loc in company.companylocation"
                                :key="loc.id"
                                class="bg-gray-50/50 hover:bg-gray-50"
                            >
                                <td colspan="3" class="py-2 pl-14 pr-6">
                                    <div class="grid grid-cols-2 lg:grid-cols-4 gap-x-6 gap-y-1 border-l-2 border-blue-100 pl-4">
                                        <div>
                                            <div class="text-[10px] uppercase tracking-wide text-blue-400">Location Name</div>
                                            <div class="text-gray-800 font-medium">{{ loc.location || '—' }}</div>
                                        </div>

                                        <div>
                                            <div class="text-[10px] uppercase tracking-wide text-blue-400">Address</div>
                                            <div class="text-gray-600">{{ loc.address || '—' }}</div>
                                        </div>

                                        <div>
                                            <div class="text-[10px] uppercase tracking-wide text-blue-400">Telephone</div>
                                            <div class="text-gray-600">{{ loc.telephone || '—' }}</div>
                                        </div>

                                        <div>
                                            <div class="text-[10px] uppercase tracking-wide text-blue-400">Telefax</div>
                                            <div class="text-gray-600">{{ loc.telefax || '—' }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-6 py-2 text-right align-middle">
                                    <button
                                        @click="openEditModal(loc, true, company)"
                                        class="p-2 rounded-md text-blue-500 hover:bg-blue-50"
                                        title="Edit location"
                                    >
                                        <PencilSquareIcon class="w-4 h-4" />
                                    </button>
                                </td>
                            </tr>
                        </template>
                    </template>

                    <tr v-if="!loading && companies.length === 0">
                        <td colspan="4" class="py-10 text-center text-gray-500">
                        No companies found.
                        </td>
                    </tr>
                    </tbody>
                </table>
                </div>

                <!-- BOTTOM PAGINATION -->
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
                        ? `Edit ${isSub ? 'Location' : 'Company'}`
                        : `Add ${isSub ? 'Location' : 'Company'}`
                    }}
                </template>

                <template #close-icon>
                    <XMarkIcon class="w-5 h-5" />
                </template>

                <!-- Parent company (read-only, shown for location modals) -->
                <div v-if="isSub" class="mb-3">
                    <label class="text-sm font-medium">Company</label>
                    <input
                        type="text"
                        :value="parentCompany?.company_name"
                        class="mt-1 w-full border rounded-lg px-3 py-2 text-sm bg-gray-100 cursor-not-allowed"
                        readonly
                    />
                </div>

                <!-- COMPANY FIELDS (add / edit) -->
                <div v-if="!isSub" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="text-sm font-medium">Company Name <span class="text-red-500">*</span></label>
                        <input
                            v-model="modalCompany.company_name"
                            :disabled="!!createdCompanyId"
                            :class="['mt-1 w-full border rounded-lg px-3 py-2 text-sm disabled:bg-gray-100', companyErrors.company_name ? 'input-error' : '']"
                            placeholder="Enter company name"
                        />
                        <span v-if="companyErrors.company_name" class="text-red-500 text-xs">
                            {{ companyErrors.company_name }}
                        </span>
                    </div>

                    <div>
                        <label class="text-sm font-medium">Company Code <span class="text-red-500">*</span></label>
                        <input
                            v-model="modalCompany.company_code"
                            :disabled="!!createdCompanyId"
                            :class="['mt-1 w-full border rounded-lg px-3 py-2 text-sm disabled:bg-gray-100', companyErrors.company_code ? 'input-error' : '']"
                            placeholder="Enter company code"
                        />
                        <span v-if="companyErrors.company_code" class="text-red-500 text-xs">
                            {{ companyErrors.company_code }}
                        </span>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="text-sm font-medium">Company Logo <span class="text-red-500">*</span></label>
                        <div class="mt-1 flex items-center gap-3">
                            <div class="h-14 w-14 border rounded flex items-center justify-center overflow-hidden bg-gray-50 shrink-0">
                                <img
                                    :src="logoPreview || DEFAULT_LOGO"
                                    @error="onLogoError"
                                    class="h-full w-full object-cover"
                                    :class="{ 'opacity-60': !logoPreview }"
                                    alt="Company logo preview"
                                />
                            </div>

                            <input
                                type="file"
                                accept="image/*"
                                @change="handleLogoUpload"
                                :disabled="!!createdCompanyId"
                                :class="['border px-3 py-2 rounded text-sm w-full', companyErrors.company_logo ? 'input-error' : '']"
                            />
                        </div>
                        <span v-if="companyErrors.company_logo" class="text-red-500 text-xs">
                            {{ companyErrors.company_logo }}
                        </span>
                    </div>
                </div>

                <!-- LOCATION: edit (single) -->
                <div v-if="isSub && isEdit" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="text-sm font-medium">Location Name <span class="text-red-500">*</span></label>
                        <input
                            v-model="modalLocation.location"
                            :class="['mt-1 w-full border rounded-lg px-3 py-2 text-sm', locationErrors.location ? 'input-error' : '']"
                            placeholder="Enter location name"
                        />
                        <span v-if="locationErrors.location" class="text-red-500 text-xs">
                            {{ locationErrors.location }}
                        </span>
                    </div>

                    <div>
                        <label class="text-sm font-medium">Address <span class="text-red-500">*</span></label>
                        <input
                            v-model="modalLocation.address"
                            :class="['mt-1 w-full border rounded-lg px-3 py-2 text-sm', locationErrors.address ? 'input-error' : '']"
                            placeholder="Enter address"
                        />
                        <span v-if="locationErrors.address" class="text-red-500 text-xs">
                            {{ locationErrors.address }}
                        </span>
                    </div>

                    <div>
                        <label class="text-sm font-medium">Telephone Number</label>
                        <input
                            v-model="modalLocation.telephone"
                            class="mt-1 w-full border rounded-lg px-3 py-2 text-sm"
                            placeholder="Enter telephone number"
                        />
                    </div>

                    <div>
                        <label class="text-sm font-medium">Telefax</label>
                        <input
                            v-model="modalLocation.telefax"
                            class="mt-1 w-full border rounded-lg px-3 py-2 text-sm"
                            placeholder="Enter telefax"
                        />
                    </div>
                </div>

                <!-- LOCATIONS: add (multiple) - new company or existing company -->
                <div v-if="!isEdit" :class="isSub ? '' : 'mt-3'">
                    <div class="flex items-baseline justify-between">
                        <label class="text-sm font-medium">
                            {{ isSub ? 'Location(s)' : 'Locations' }}
                            <span class="text-red-500">*</span>
                            <span class="text-xs font-normal text-gray-500">({{ locationRows.length }})</span>
                        </label>
                        <span v-if="!isSub" class="text-xs text-gray-500">At least one required</span>
                    </div>

                    <!-- Only this list scrolls; the rest of the modal stays in view -->
                    <div
                        ref="locationListEl"
                        class="mt-2 flex flex-col gap-2 max-h-[35vh] sm:max-h-[40vh] overflow-y-auto pr-1"
                    >
                        <div
                            v-for="(row, index) in locationRows"
                            :key="index"
                            class="relative border rounded-lg p-2"
                            :class="locationRows.length > 1 ? 'pr-9' : ''"
                        >
                            <button
                                v-if="locationRows.length > 1"
                                @click="removeLocationRow(index)"
                                type="button"
                                class="absolute top-2 right-2 p-1 rounded-md text-red-500 hover:bg-red-50"
                                title="Remove location"
                            >
                                <XMarkIcon class="w-4 h-4" />
                            </button>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                <div>
                                    <input
                                        v-model="row.location"
                                        @input="validateLocationRows"
                                        title="Location name (required)"
                                        :class="['w-full border rounded-lg px-3 py-2 text-sm', row.errors.location ? 'input-error' : '']"
                                        placeholder="Location name *"
                                    />
                                    <span v-if="row.errors.location" class="text-red-500 text-xs">
                                        {{ row.errors.location }}
                                    </span>
                                </div>

                                <div>
                                    <input
                                        v-model="row.address"
                                        @input="row.errors.address = ''"
                                        title="Address (required)"
                                        :class="['w-full border rounded-lg px-3 py-2 text-sm', row.errors.address ? 'input-error' : '']"
                                        placeholder="Address *"
                                    />
                                    <span v-if="row.errors.address" class="text-red-500 text-xs">
                                        {{ row.errors.address }}
                                    </span>
                                </div>

                                <input
                                    v-model="row.telephone"
                                    title="Telephone number (optional)"
                                    class="w-full border rounded-lg px-3 py-2 text-sm"
                                    placeholder="Telephone"
                                />

                                <input
                                    v-model="row.telefax"
                                    title="Telefax (optional)"
                                    class="w-full border rounded-lg px-3 py-2 text-sm"
                                    placeholder="Telefax"
                                />
                            </div>
                        </div>
                    </div>

                    <button
                        @click="addLocationRow"
                        type="button"
                        class="mt-2 inline-flex items-center gap-1 text-sm text-blue-600 hover:text-blue-700"
                    >
                        <PlusIcon class="w-4 h-4" />
                        Add another location
                    </button>
                </div>

                <template #footer>
                    <button
                        @click="showModal = false"
                        class="px-4 py-2 text-sm bg-gray-100 rounded-lg"
                        :disabled="isSaving"
                    >
                        Cancel
                    </button>

                    <button
                        @click="handleSave"
                        class="px-4 py-2 text-sm bg-blue-600 text-white rounded-lg disabled:opacity-50 disabled:cursor-not-allowed"
                        :disabled="isSaving || !canSave"
                    >
                        {{ isSaving ? 'Saving...' : 'Save' }}
                    </button>
                </template>
            </modal>
        </Teleport>
    </navigation>
</template>