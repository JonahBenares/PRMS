<script setup>
import { ref, reactive, computed, watch, onMounted, onUnmounted, nextTick } from 'vue'
import axios from 'axios'

import searchbox from '@/composables/searchbox.vue'
import pagination from '@/composables/pagination.vue'
import navigation from '@/components/layouts/navigation.vue'
import modal from '@/components/modal.vue'
import { useRole } from '@/composables/useRole'
import {
    Bars3Icon, PencilSquareIcon, PlusIcon, XMarkIcon, ChevronRightIcon, ChevronDownIcon
} from '@heroicons/vue/24/solid'

// admin: add and edit. power user and user: view only.
const { isAdmin } = useRole()

const DEFAULT_LOGO = '/storage/logos/default-logo.jpg'
const INPUT = 'w-full border rounded-lg px-3 py-2 text-sm disabled:bg-gray-100'
const FIELDS = [
    { key: 'location', label: 'Location Name', required: true, span: 'col-span-2 sm:col-span-1' },
    { key: 'location_code', label: 'Location Code', required: true, span: 'col-span-2 sm:col-span-1' },
    { key: 'address', label: 'Address', required: true, span: 'col-span-2' },
    { key: 'telephone', label: 'Telephone', span: 'col-span-1' },
    { key: 'telefax', label: 'Telefax', span: 'col-span-1' }
]
const COLUMNS = [
    { key: 'company_name', label: 'Company' },
    { key: 'company_code', label: 'Code' }
]

// ---------- TABLE ----------
const companies = ref([])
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
        const { data } = await axios.get('/api/companies', {
            params: {
                page: page.value,
                per_page: perPage.value,
                search: search.value.trim(),
                sort_by: sortBy.value,
                sort_dir: sortDir.value
            },
            signal: current.signal
        })

        companies.value = data.data
        total.value = data.total
        lastPage.value = data.last_page

        if (page.value > data.last_page) page.value = data.last_page
    } catch (err) {
        if (axios.isCancel(err)) return
        console.error(err)
        companies.value = []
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

// ---------- STATE ----------
const showModal = ref(false)
const isSaving = ref(false)
const isEdit = ref(false)
const isSub = ref(false) // true = location modal
const parentCompany = ref(null)
const createdCompanyId = ref(null) // prevents re-creating the company on retry
const logoPreview = ref(null)
const locationListEl = ref(null)
const editLocations = ref([]) // default checkboxes in Edit Company
const formError = ref('')

const modalCompany = reactive({ id: null, company_name: '', company_code: '', company_logo: null })
const companyErrors = reactive({ company_name: '', company_code: '', company_logo: '' })

const newLocationRow = () => ({
    location: '', location_code: '', address: '', telephone: '', telefax: '', is_default: false,
    errors: { location: '', location_code: '', address: '' }
})
const locationRows = ref([newLocationRow()]) // add (multiple)
const modalLocation = reactive({ id: null, ...newLocationRow() }) // edit (single)

// close the modal if admin access is removed while it is open
watch(isAdmin, (admin) => {
    if (!admin) showModal.value = false
})

// ---------- VALIDATION ----------
const isDefault = (loc) => !!Number(loc.is_default)
const normalize = (s) => (s || '').trim().toLowerCase()

const companyExists = (field, value, excludeId) =>
    companies.value.some(c => c.id !== excludeId && normalize(c[field]) === normalize(value))

const locationValueExists = (field, value, companyId, excludeId = null) =>
    (companies.value.find(c => c.id === companyId)?.companylocation || [])
        .some(l => l.id !== excludeId && normalize(l[field]) === normalize(value))

const validateLocationRows = () => {
    const names = locationRows.value.map(r => normalize(r.location))
    const codes = locationRows.value.map(r => normalize(r.location_code))

    locationRows.value.forEach((row, i) => {
        row.errors.location_code = ''
        if (codes[i] && codes.filter(c => c === codes[i]).length > 1) {
            row.errors.location_code = 'Duplicate location code entered.'
        } else if (codes[i] && parentCompany.value &&
            locationValueExists('location_code', codes[i], parentCompany.value.id)) {
            row.errors.location_code = 'This location code already exists.'
        }

        row.errors.location = ''
        if (!names[i]) return

        if (names.filter(n => n === names[i]).length > 1) {
            row.errors.location = 'Duplicate location name entered.'
        } else if (parentCompany.value && locationValueExists('location', names[i], parentCompany.value.id)) {
            row.errors.location = 'This location name already exists.'
        }
    })
}

const requireFields = (item) => {
    if (!item.location.trim()) item.errors.location = 'Location name is required.'
    if (!item.location_code.trim()) item.errors.location_code = 'Location code is required.'
    if (!item.address.trim()) item.errors.address = 'Address is required.'
    return !!(item.errors.location || item.errors.location_code || item.errors.address)
}

const onFieldInput = (item, key) => {
    if (key === 'address') item.errors.address = ''
    if ((key === 'location' || key === 'location_code') && !isEdit.value) validateLocationRows()
}

const checkCompany = (field, label) => {
    const value = modalCompany[field].trim()
    companyErrors[field] = value && companyExists(field, value, modalCompany.id)
        ? `This company ${label} already exists.` : ''
}
watch(() => modalCompany.company_name, () => checkCompany('company_name', 'name'))
watch(() => modalCompany.company_code, () => checkCompany('company_code', 'code'))

watch(() => modalLocation.location, (val) => {
    modalLocation.errors.location =
        val.trim() && locationValueExists('location', val, parentCompany.value?.id, modalLocation.id)
            ? 'This location name already exists.' : ''
})

watch(() => modalLocation.location_code, (val) => {
    modalLocation.errors.location_code =
        val.trim() && locationValueExists('location_code', val, parentCompany.value?.id, modalLocation.id)
            ? 'This location code already exists.' : ''
})

const rowsComplete = () => locationRows.value.every(r =>
    r.location.trim() && r.location_code.trim() && r.address.trim() &&
    !r.errors.location && !r.errors.location_code && !r.errors.address)

// Snapshot of the editable values, used to detect changes
const originalState = ref('')

const currentState = () => JSON.stringify(isSub.value
    ? locationPayload(modalLocation, parentCompany.value?.id)
    : [
        modalCompany.company_name.trim(),
        modalCompany.company_code.trim(),
        modalCompany.company_logo instanceof File,
        editLocations.value.map(l => [l.id, !!l.is_default])
    ])

const hasChanges = computed(() => !isEdit.value || currentState() !== originalState.value)

const canSave = computed(() => {
    if (!isAdmin.value || isSaving.value || !hasChanges.value) return false

    if (!isSub.value) {
        const ok = modalCompany.company_name.trim() && modalCompany.company_code.trim() &&
            (isEdit.value || modalCompany.company_logo) && !companyErrors.company_name && !companyErrors.company_code
        return !!ok && (isEdit.value || rowsComplete())
    }

    if (isEdit.value) {
        return !!(modalLocation.location.trim() && modalLocation.location_code.trim() && modalLocation.address.trim() &&
            !modalLocation.errors.location && !modalLocation.errors.location_code)
    }

    return rowsComplete()
})

// ---------- MODAL ----------
const resetState = (edit, sub, parent) => {
    isEdit.value = edit
    isSub.value = sub
    parentCompany.value = parent
    createdCompanyId.value = null
    formError.value = ''
    locationRows.value = [newLocationRow()]
    Object.assign(companyErrors, { company_name: '', company_code: '', company_logo: '' })
}

const openAddModal = (parent = null) => {
    if (!isAdmin.value) return
    resetState(false, !!parent, parent)

    if (!parent) {
        Object.assign(modalCompany, { id: null, company_name: '', company_code: '', company_logo: null })
        logoPreview.value = null
    }
    showModal.value = true
}

const openEditModal = (item, sub = false, parent = null) => {
    if (!isAdmin.value) return
    resetState(true, sub, parent)

    if (sub) {
        Object.assign(modalLocation, {
            id: item.id,
            location: item.location || '',
            location_code: item.location_code || '',
            address: item.address || '',
            telephone: item.telephone || '',
            telefax: item.telefax || '',
            is_default: isDefault(item),
            errors: { location: '', location_code: '', address: '' }
        })
    } else {
        Object.assign(modalCompany, {
            id: item.id,
            company_name: item.company_name || '',
            company_code: item.company_code || '',
            company_logo: item.company_logo || null
        })
        logoPreview.value = item.company_logo ? `/storage/logos/${item.company_logo}` : null
        editLocations.value = (item.companylocation || []).map(l => ({ ...l, is_default: isDefault(l) }))
    }
    originalState.value = currentState()
    showModal.value = true
}

const handleLogoUpload = (e) => {
    const file = e.target.files[0]
    if (!file) return

    modalCompany.company_logo = file
    logoPreview.value = URL.createObjectURL(file)
    companyErrors.company_logo = ''
}

const addLocationRow = async () => {
    locationRows.value.push(newLocationRow())
    validateLocationRows()
    await nextTick()
    locationListEl.value?.scrollTo({ top: locationListEl.value.scrollHeight, behavior: 'smooth' })
}

const removeLocationRow = (index) => {
    locationRows.value.splice(index, 1)
    validateLocationRows()
}

// ---------- SAVE ----------
const locationPayload = (item, companyId) => ({
    company_id: companyId,
    location: item.location.trim(),
    location_code: item.location_code.trim(),
    address: item.address.trim(),
    telephone: (item.telephone || '').trim(),
    telefax: (item.telefax || '').trim(),
    is_default: item.is_default
})

const applyServerErrors = (err, target) => {
    formError.value = err.response?.data?.message || err.message
    if (err.response?.status !== 422) return console.error(err)

    Object.entries(err.response.data.errors || {}).forEach(([key, messages]) => {
        if (key in target) target[key] = messages[0]
    })
}

// Saved rows are removed, so a retry only sends what is left
const saveLocationRows = async (companyId) => {
    for (const row of [...locationRows.value]) {
        try {
            await axios.post('/api/company_locations', locationPayload(row, companyId))
            locationRows.value = locationRows.value.filter(r => r !== row)
        } catch (err) {
            applyServerErrors(err, row.errors)
            return false
        }
    }
    return true
}

const saveCompany = async () => {
    const formData = new FormData()
    formData.append('company_name', modalCompany.company_name.trim())
    formData.append('company_code', modalCompany.company_code.trim())
    if (modalCompany.company_logo instanceof File) {
        formData.append('company_logo', modalCompany.company_logo)
    }

    if (isEdit.value) {
        formData.append('sync_defaults', '1')
        editLocations.value
            .filter(l => l.is_default)
            .forEach(l => formData.append('default_location_ids[]', l.id))

        await axios.post(`/api/companies/${modalCompany.id}?_method=PUT`, formData)
        return true
    }

    if (!createdCompanyId.value) {
        const res = await axios.post('/api/companies', formData)
        createdCompanyId.value = res.data.id ?? res.data.data?.id
    }
    return saveLocationRows(createdCompanyId.value)
}

const saveLocationEdit = async () => {
    await axios.put(`/api/company_locations/${modalLocation.id}`,
        locationPayload(modalLocation, parentCompany.value.id))
    return true
}

const handleSave = async () => {
    if (!canSave.value) return

    if (isSub.value && isEdit.value) {
        if (requireFields(modalLocation)) return
    } else if (!isEdit.value) {
        validateLocationRows()
        if (locationRows.value.map(requireFields).includes(true)) return
    }

    try {
        isSaving.value = true
        formError.value = ''

        let done
        if (!isSub.value) done = await saveCompany()
        else if (isEdit.value) done = await saveLocationEdit()
        else done = await saveLocationRows(parentCompany.value.id)

        await fetchData()
        if (done) showModal.value = false
    } catch (err) {
        applyServerErrors(err, isSub.value ? modalLocation.errors : companyErrors)
    } finally {
        isSaving.value = false
    }
}

// ---------- COLLAPSIBLE LOCATIONS ----------
const expanded = ref(new Set())
const isExpanded = (id) => expanded.value.has(id)

const toggle = (id) => {
    const next = new Set(expanded.value)
    next.has(id) ? next.delete(id) : next.add(id)
    expanded.value = next
}

const expandableIds = computed(() => companies.value.filter(c => c.companylocation?.length).map(c => c.id))
const allExpanded = computed(() =>
    expandableIds.value.length > 0 && expandableIds.value.every(isExpanded))
const toggleAll = () => {
    expanded.value = new Set(allExpanded.value ? [] : expandableIds.value)
}

const onLogoError = (e) => {
    e.target.onerror = null
    e.target.src = DEFAULT_LOGO
}
</script>

<template>
    <navigation>
        <section class="py-8 fade-up">
            <div class="bg-white rounded-2xl shadow-xl max-w-6xl mx-auto">
                <div class="px-6 py-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <h2 class="text-2xl font-bold text-gray-600">Companies</h2>
                    <div class="flex flex-col sm:flex-row sm:items-center gap-3 w-full sm:w-auto">
                        <div class="w-full sm:w-96"><searchbox v-model="search" /></div>
                        <button v-if="isAdmin" @click="openAddModal()"
                            class="inline-flex items-center justify-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg shadow hover:bg-blue-700">
                            <PlusIcon class="w-4 h-4" /> Add Company
                        </button>
                    </div>
                </div>

                <div class="border-b">
                    <pagination :page="page" :per-page="perPage" :last-page="lastPage" :total="total"
                        @update:page="page = $event" @update:perPage="perPage = $event" />
                </div>

                <div class="flex justify-end px-6 py-2 text-xs">
                    <button @click="toggleAll" :disabled="!expandableIds.length"
                        class="text-blue-600 hover:underline disabled:opacity-40">
                        {{ allExpanded ? 'Collapse all' : 'Expand all' }}
                    </button>
                </div>

                <div :class="['overflow-x-auto transition-opacity', loading && companies.length ? 'opacity-60' : '']">
                    <table class="min-w-full text-sm text-left">
                        <thead class="bg-gray-100">
                            <tr class="text-gray-600 uppercase text-xs tracking-wide">
                                <th v-for="col in COLUMNS" :key="col.key" class="px-6 py-3"
                                    :aria-sort="sortBy === col.key ? (sortDir === 'asc' ? 'ascending' : 'descending') : 'none'">
                                    <button type="button" @click="toggleSort(col.key)"
                                        class="inline-flex items-center gap-1 uppercase font-bold hover:text-blue-600">
                                        {{ col.label }}
                                        <ChevronDownIcon :class="['w-3 h-3 transition',
                                            sortBy === col.key ? 'text-blue-600' : 'opacity-30',
                                            sortBy === col.key && sortDir === 'asc' ? 'rotate-180' : '']" />
                                    </button>
                                </th>
                                <th class="px-6 py-3">Logo</th>
                                <th v-if="isAdmin" class="px-6 py-3 w-1"><Bars3Icon class="size-4 mx-auto" /></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <template v-for="company in companies" :key="company.id">
                                <tr class="font-medium hover:bg-gray-50"
                                    :class="{ 'cursor-pointer': company.companylocation?.length }"
                                    @click="company.companylocation?.length && toggle(company.id)">
                                    <td class="px-6 py-2 text-gray-800">
                                        <div class="flex items-center gap-2">
                                            <ChevronRightIcon class="w-4 h-4 text-gray-500 transition-transform"
                                                :class="{ 'rotate-90': isExpanded(company.id), 'opacity-30': !company.companylocation?.length }" />
                                            <span>{{ company.company_name }}</span>
                                            <span v-if="company.companylocation?.length"
                                                class="text-xs font-normal text-blue-600 bg-blue-50 rounded-full px-2 py-0.5">
                                                {{ company.companylocation.length }}
                                                {{ company.companylocation.length === 1 ? 'location' : 'locations' }}
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-6 py-2 text-gray-600">{{ company.company_code }}</td>
                                    <td class="px-6 py-2">
                                        <img :src="company.company_logo ? `/storage/logos/${company.company_logo}` : DEFAULT_LOGO"
                                            @error="onLogoError" class="h-10 w-10 object-cover rounded" alt="Company logo" />
                                    </td>
                                    <td v-if="isAdmin" class="px-6 py-2">
                                        <div class="flex justify-end gap-1">
                                            <button @click.stop="openEditModal(company)" title="Edit"
                                                class="p-2 rounded-md text-blue-600 hover:bg-blue-50">
                                                <PencilSquareIcon class="w-4 h-4" />
                                            </button>
                                            <button @click.stop="openAddModal(company)" title="Add location"
                                                class="p-2 rounded-md text-green-600 hover:bg-green-50">
                                                <PlusIcon class="w-4 h-4" />
                                            </button>
                                        </div>
                                    </td>
                                </tr>

                                <template v-if="isExpanded(company.id)">
                                    <tr v-for="loc in company.companylocation" :key="loc.id" :class="isDefault(loc) ? 'bg-green-50' : 'bg-gray-50/50'">
                                        <td colspan="3" class="py-2 pl-14 pr-6">
                                            <div class="grid grid-cols-2 lg:grid-cols-5 gap-x-6 gap-y-1 border-l-4 pl-4"
                                                :class="isDefault(loc) ? 'border-green-500' : 'border-blue-100'">
                                                <div v-for="field in FIELDS" :key="field.key">
                                                    <div class="text-[10px] uppercase tracking-wide text-blue-400">{{ field.label }}</div>
                                                    <div class="text-gray-700">
                                                        {{ loc[field.key] || '—' }}
                                                        <span v-if="field.key === 'location' && isDefault(loc)"
                                                            class="ml-1 text-xs font-semibold text-white bg-green-600 rounded-full px-2 py-0.5">★ Default</span>
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                        <td v-if="isAdmin" class="px-6 py-2 text-right">
                                            <button @click="openEditModal(loc, true, company)" title="Edit location"
                                                class="p-2 rounded-md text-blue-500 hover:bg-blue-50">
                                                <PencilSquareIcon class="w-4 h-4" />
                                            </button>
                                        </td>
                                    </tr>
                                </template>
                            </template>

                            <tr v-if="loading && !companies.length">
                                <td :colspan="isAdmin ? 4 : 3" class="py-10 text-center text-gray-400">Loading...</td>
                            </tr>
                            <tr v-if="!loading && !companies.length">
                                <td :colspan="isAdmin ? 4 : 3" class="py-10 text-center text-gray-500">No companies found.</td>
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
            <modal v-model="showModal">
                <template #title>{{ isEdit ? 'Edit' : 'Add' }} {{ isSub ? 'Location' : 'Company' }}</template>
                <template #close-icon><XMarkIcon class="w-5 h-5" /></template>

                <div v-if="isSub" class="mb-3">
                    <label class="text-sm font-medium">Company</label>
                    <input :value="parentCompany?.company_name" :class="[INPUT, 'mt-1 bg-gray-100']" readonly />
                </div>

                <!-- COMPANY FIELDS -->
                <div v-if="!isSub" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="text-sm font-medium">Company Name <span class="text-red-500">*</span></label>
                        <input v-model="modalCompany.company_name" :disabled="!!createdCompanyId"
                            :class="[INPUT, 'mt-1', { 'input-error': companyErrors.company_name }]" placeholder="Enter company name" />
                        <span class="text-red-500 text-xs">{{ companyErrors.company_name }}</span>
                    </div>
                    <div>
                        <label class="text-sm font-medium">Company Code <span class="text-red-500">*</span></label>
                        <input v-model="modalCompany.company_code" :disabled="!!createdCompanyId"
                            :class="[INPUT, 'mt-1', { 'input-error': companyErrors.company_code }]" placeholder="Enter company code" />
                        <span class="text-red-500 text-xs">{{ companyErrors.company_code }}</span>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="text-sm font-medium">Company Logo <span v-if="!isEdit" class="text-red-500">*</span></label>
                        <div class="mt-1 flex items-center gap-3">
                            <img :src="logoPreview || DEFAULT_LOGO" @error="onLogoError"
                                class="h-14 w-14 border rounded object-cover shrink-0" alt="Company logo preview" />
                            <input type="file" accept=".jpg,.jpeg,.png,.webp" @change="handleLogoUpload"
                                :disabled="!!createdCompanyId" :class="[INPUT, { 'input-error': companyErrors.company_logo }]" />
                        </div>
                        <span class="text-red-500 text-xs">{{ companyErrors.company_logo }}</span>
                    </div>
                </div>

                <!-- DEFAULT LOCATIONS (edit company) -->
                <div v-if="!isSub && isEdit && editLocations.length" class="mt-3">
                    <label class="text-sm font-medium">Default location(s) for print header</label>
                    <div class="mt-2 flex flex-col gap-2 max-h-[30vh] overflow-y-auto">
                        <label v-for="loc in editLocations" :key="loc.id"
                            class="flex items-start gap-2 border rounded-lg p-2 text-sm cursor-pointer">
                            <input type="checkbox" v-model="loc.is_default" class="mt-1" />
                            <span>
                                <span class="font-medium">{{ loc.location_code ? `${loc.location_code} - ` : '' }}{{ loc.location }}</span>
                                <span class="block text-xs text-gray-500">{{ loc.address }}</span>
                            </span>
                        </label>
                    </div>
                </div>

                <!-- EDIT LOCATION -->
                <div v-if="isSub && isEdit" class="grid grid-cols-2 gap-3">
                    <div v-for="field in FIELDS" :key="field.key" :class="field.span">
                        <label class="text-sm font-medium">
                            {{ field.label }} <span v-if="field.required" class="text-red-500">*</span>
                        </label>
                        <input v-model="modalLocation[field.key]" @input="onFieldInput(modalLocation, field.key)"
                            :class="[INPUT, 'mt-1', { 'input-error': modalLocation.errors[field.key] }]" />
                        <span class="text-red-500 text-xs">{{ modalLocation.errors[field.key] }}</span>
                    </div>
                    <label class="col-span-2 inline-flex items-center gap-2 text-sm">
                        <input type="checkbox" v-model="modalLocation.is_default" /> Default for print header
                    </label>
                </div>

                <!-- ADD LOCATIONS -->
                <div v-if="!isEdit" class="mt-3">
                    <label class="text-sm font-medium">
                        Locations <span class="text-red-500">*</span>
                        <span class="text-xs font-normal text-gray-500">({{ locationRows.length }})</span>
                    </label>
                    <div ref="locationListEl" class="mt-2 flex flex-col gap-2 max-h-[35vh] overflow-y-auto pr-1">
                        <div v-for="(row, index) in locationRows" :key="index" class="relative border rounded-lg p-2"
                            :class="{ 'pr-9': locationRows.length > 1 }">
                            <button v-if="locationRows.length > 1" type="button" @click="removeLocationRow(index)"
                                class="absolute top-2 right-2 p-1 rounded-md text-red-500 hover:bg-red-50" title="Remove location">
                                <XMarkIcon class="w-4 h-4" />
                            </button>
                            <div class="grid grid-cols-2 gap-2">
                                <div v-for="field in FIELDS" :key="field.key" :class="field.span">
                                    <input v-model="row[field.key]" @input="onFieldInput(row, field.key)"
                                        :class="[INPUT, { 'input-error': row.errors[field.key] }]"
                                        :placeholder="field.required ? `${field.label} *` : field.label" />
                                    <span class="text-red-500 text-xs">{{ row.errors[field.key] }}</span>
                                </div>
                                <label class="col-span-2 inline-flex items-center gap-2 text-sm">
                                    <input type="checkbox" v-model="row.is_default" /> Default for print header
                                </label>
                            </div>
                        </div>
                    </div>
                    <button type="button" @click="addLocationRow"
                        class="mt-2 inline-flex items-center gap-1 text-sm text-blue-600 hover:text-blue-700">
                        <PlusIcon class="w-4 h-4" /> Add another location
                    </button>
                </div>

                <p v-if="formError" class="mt-2 text-sm text-red-500">{{ formError }}</p>

                <template #footer>
                    <button @click="showModal = false" :disabled="isSaving"
                        class="px-4 py-2 text-sm bg-gray-100 rounded-lg">Cancel</button>
                    <button @click="handleSave" :disabled="!canSave"
                        class="px-4 py-2 text-sm bg-blue-600 text-white rounded-lg disabled:opacity-50 disabled:cursor-not-allowed">
                        {{ isSaving ? 'Saving...' : 'Save' }}
                    </button>
                </template>
            </modal>
        </Teleport>
    </navigation>
</template>