<script setup>
import { ref, reactive, computed, watch, onMounted, onBeforeUnmount } from "vue";
import axios from "axios";
import { Bars3Icon, PlusIcon, XMarkIcon, PencilSquareIcon, ExclamationTriangleIcon, ArrowsUpDownIcon, ChevronDownIcon, MagnifyingGlassIcon, TrashIcon } from '@heroicons/vue/24/solid';
import navigation from "@/components/layouts/navigation.vue";
import modal from "@/components/modal.vue";
import searchselect from "@/composables/searchselect.vue";

// No useTable / pagination here: the list is small and must be shown whole for drag & drop ordering

const companies = ref([])
const employees = ref([])
const signatories = ref([])
const loading = ref(false)
const isSaving = ref(false)

// Company / Location (ids)
const selectedCompany = ref('')
const selectedLocation = ref('')

const locations = computed(() =>
    companies.value.find(c => c.id === selectedCompany.value)?.companylocation ?? []
)

// list + Add button only show when BOTH are selected
const isReady = computed(() => !!selectedCompany.value && !!selectedLocation.value)

const normalize = (str) => (str || '').trim().toLowerCase()

// -------------------
// ROLES (the logged-in user comes from /api/user, same as Employees.vue)
//   Admin      -> all features
//   Power User -> view + ADD employees to an existing signatory
//   anyone else -> view only
// The server enforces the same rules, this only hides what the user can't do.
// -------------------
const currentUser = ref(null)

const getCurrentUser = async () => {
    try {
        const response = await axios.get('/api/user')
        currentUser.value = response.data.user ?? response.data
    } catch (err) {
        if (err.response?.status === 401) currentUser.value = null // logged out -> view only
        else console.error(err)
    }
}

const role = computed(() => normalize(currentUser.value?.role))
const isAdmin = computed(() => role.value === 'admin')
const isPowerUser = computed(() => role.value === 'power user')
const canEdit = computed(() => isAdmin.value || isPowerUser.value)

const roleLabel = computed(() => isAdmin.value ? 'Admin' : isPowerUser.value ? 'Power User' : 'View only')
const roleBadgeClass = computed(() =>
    isAdmin.value ? 'bg-purple-50 text-purple-700 ring-purple-200'
        : isPowerUser.value ? 'bg-amber-50 text-amber-700 ring-amber-200'
        : 'bg-blue-50 text-blue-700 ring-blue-200'
)

// REAL-TIME ROLE CHECK: every 30 seconds and whenever the tab gets focus again
const ROLE_CHECK_MS = 30000
let roleTimer = null
const onVisibility = () => { if (document.visibilityState === 'visible') getCurrentUser() }

const accessNotice = ref('')
let noticeTimer = null

watch(role, (now, before) => {
    if (!before || now === before) return // first load, nothing changed

    // the role changed while the page was open: drop whatever the new role may not do
    if (isReordering.value) cancelReorder()
    if (showModal.value) showModal.value = false
    closeDropdown()

    accessNotice.value = `Your access changed to ${roleLabel.value}. The page was updated.`
    clearTimeout(noticeTimer)
    noticeTimer = setTimeout(() => { accessNotice.value = '' }, 6000)
})

// -------------------
// FETCH
// -------------------
const fetchOptions = async () => {
    try {
        const [companyRes, employeeRes] = await Promise.all([
            axios.get('/api/signatories/all_company'),
            axios.get('/api/signatories/all_employee'),
        ])
        companies.value = companyRes.data.company
        employees.value = employeeRes.data.employee
    } catch (err) {
        console.error(err)
    }
}

const fetchData = async () => {
    if (!isReady.value) {
        signatories.value = []
        return
    }

    try {
        loading.value = true
        const res = await axios.get('/api/signatories', {
            params: { company_location_id: selectedLocation.value }
        })
        signatories.value = res.data
    } catch (err) {
        console.error(err)
    } finally {
        loading.value = false
    }
}

const onDocumentMouseDown = (e) => {
    if (!e.target.closest('[data-emp-dropdown]')) closeDropdown()
}

const onWindowScroll = (e) => {
    if (e.target?.closest?.('[data-emp-dropdown]')) return // scrolling inside the list is fine
    closeDropdown()
}

onMounted(() => {
    getCurrentUser()
    fetchOptions()
    roleTimer = setInterval(getCurrentUser, ROLE_CHECK_MS)
    window.addEventListener('focus', getCurrentUser)
    document.addEventListener('visibilitychange', onVisibility)
    document.addEventListener('mousedown', onDocumentMouseDown)
    window.addEventListener('scroll', onWindowScroll, true)
    window.addEventListener('resize', closeDropdown)
})
onBeforeUnmount(() => {
    clearInterval(roleTimer)
    clearTimeout(noticeTimer)
    window.removeEventListener('focus', getCurrentUser)
    document.removeEventListener('visibilitychange', onVisibility)
    document.removeEventListener('mousedown', onDocumentMouseDown)
    window.removeEventListener('scroll', onWindowScroll, true)
    window.removeEventListener('resize', closeDropdown)
})

watch(selectedCompany, () => { selectedLocation.value = '' })
watch(selectedLocation, fetchData)

// -------------------
// EMPLOYEE / DEFAULT HELPERS (a signatory can have more than one default)
// -------------------
const employeeName = (id) => employees.value.find(e => e.id === id)?.employee_name ?? '—'
const assignedIds = (signatory) => signatory.employees.map(e => e.id)
const isDefault = (emp) => Number(emp.pivot.default) === 1
const defaultEmployees = (signatory) => signatory.employees.filter(isDefault)
const defaultIds = (signatory) => defaultEmployees(signatory).map(e => e.id)
const employeeLabel = (emp) => `${emp.employee_name}${isDefault(emp) ? ' (Default)' : ''}`

// Preview of the PR dropdown: defaults first, then the rest by name (search only, no selecting)
const previewOptions = (signatory) =>
    [...signatory.employees].sort((a, b) =>
        Number(isDefault(b)) - Number(isDefault(a)) || a.employee_name.localeCompare(b.employee_name)
    )

// Searchable employee dropdown (one open at a time)
const vFocus = { mounted: (el) => el.focus() }
const openDropdownId = ref(null)
const dropdownSearch = ref('')
const dropdownPos = reactive({ top: 0, left: 0, maxHeight: 224 })

const closeDropdown = () => {
    openDropdownId.value = null
    dropdownSearch.value = ''
}

const toggleDropdown = (signatory, e) => {
    if (isReordering.value) return
    if (openDropdownId.value === signatory.id) return closeDropdown()

    // always open BELOW the trigger (fixed position, so the table can't clip it)
    const rect = e.currentTarget.getBoundingClientRect()
    dropdownPos.top = rect.bottom + 4
    dropdownPos.left = Math.max(8, Math.min(rect.left, window.innerWidth - 296))
    dropdownPos.maxHeight = Math.max(120, Math.min(224, window.innerHeight - rect.bottom - 80))

    dropdownSearch.value = ''
    openDropdownId.value = signatory.id
}

const openSignatory = computed(() =>
    displayList.value.find(s => s.id === openDropdownId.value) ?? null
)

const filteredOptions = (signatory) => {
    const q = normalize(dropdownSearch.value)
    return previewOptions(signatory).filter(emp => normalize(emp.employee_name).includes(q))
}

const signatoryNameExists = (name, excludeId = null) =>
    signatories.value.some(s =>
        s.id !== excludeId && normalize(s.signatory_name) === normalize(name)
    )

// Duplicate order + missing order (e.g. using 5 while 4 does not exist)
const getOrderError = (value, excludeId = null) => {
    const n = Number(value)
    if (!Number.isInteger(n) || n < 1) return 'Order must be a whole number starting at 1.'

    const others = signatories.value.filter(s => s.id !== excludeId)

    const clash = others.find(s => Number(s.order_no) === n)
    if (clash) return `Order ${n} is already used by "${clash.signatory_name}".`

    const used = new Set([...others.map(s => Number(s.order_no)), n])
    const missing = []
    for (let i = 1; i <= Math.max(...used); i++) if (!used.has(i)) missing.push(i)

    return missing.length
        ? `Order ${missing.join(', ')} ${missing.length > 1 ? 'are' : 'is'} missing. Use order ${missing[0]} first, or fill the gap before using ${n}.`
        : ''
}

// -------------------
// ORDER CHECKER (list)
// -------------------
const missingOrders = computed(() => {
    const used = new Set(signatories.value.map(s => Number(s.order_no)))
    const missing = []
    for (let i = 1; i <= Math.max(0, ...used); i++) if (!used.has(i)) missing.push(i)
    return missing
})

const duplicateOrders = computed(() => {
    const seen = new Set(), dup = new Set()
    signatories.value.forEach(s => seen.has(s.order_no) ? dup.add(s.order_no) : seen.add(s.order_no))
    return [...dup]
})

const hasOrderProblem = computed(() => missingOrders.value.length > 0 || duplicateOrders.value.length > 0)

// -------------------
// REORDER (Admin only)
// -------------------
const isReordering = ref(false)
const isSavingOrder = ref(false)
const orderSaveError = ref('')
const draftList = ref([])
const dragIndex = ref(null)
const overIndex = ref(null)

const displayList = computed(() => isReordering.value ? draftList.value : signatories.value)
const columnCount = computed(() => 3 + (canEdit.value ? 1 : 0) + (isReordering.value ? 1 : 0))

const hasOrderChanges = computed(() =>
    draftList.value.some((s, i) =>
        signatories.value[i]?.id !== s.id || Number(signatories.value[i]?.order_no) !== i + 1
    )
)

const startReorder = () => {
    if (!isAdmin.value) return
    draftList.value = signatories.value.map(s => ({ ...s }))
    orderSaveError.value = ''
    isReordering.value = true
}

const cancelReorder = () => {
    isReordering.value = false
    draftList.value = []
    orderSaveError.value = ''
    onDragEnd()
}

const saveOrder = async () => {
    if (isSavingOrder.value || !isAdmin.value) return

    try {
        isSavingOrder.value = true
        orderSaveError.value = ''

        const res = await axios.post('/api/signatories/reorder', {
            company_location_id: selectedLocation.value,
            ids: draftList.value.map(s => s.id)
        })

        signatories.value = res.data
        isReordering.value = false
        draftList.value = []
    } catch (err) {
        orderSaveError.value = err.response?.status === 403
            ? (err.response.data.message || 'You are not allowed to change the order.')
            : (err.response?.data?.errors?.ids?.[0] || 'Failed to save the order. Please try again.')
        console.error(err)
    } finally {
        isSavingOrder.value = false
    }
}

// "Fix order" banner: renumber 1..n right away, keeping the current sequence
const fixOrder = async () => {
    if (!isAdmin.value) return

    try {
        const res = await axios.post('/api/signatories/reorder', {
            company_location_id: selectedLocation.value,
            ids: signatories.value.map(s => s.id)
        })
        signatories.value = res.data
    } catch (err) {
        console.error(err)
        await fetchData()
    }
}

const onDragStart = (i, e) => {
    if (!isReordering.value) return
    dragIndex.value = i
    e.dataTransfer.effectAllowed = 'move'
}
const onDragOver = (i) => { if (isReordering.value) overIndex.value = i }
const onDragEnd = () => { dragIndex.value = null; overIndex.value = null }

const onDrop = (i) => {
    if (!isReordering.value || dragIndex.value === null || dragIndex.value === i) return onDragEnd()

    const list = [...draftList.value]
    const [moved] = list.splice(dragIndex.value, 1)
    list.splice(i, 0, moved)

    draftList.value = list.map((s, idx) => ({ ...s, order_no: idx + 1 }))
    onDragEnd()
}

// -------------------
// MODAL STATE
// -------------------
const showModal = ref(false);
const isEdit = ref(false);
const newEmployeeIds = ref([]);
const originalEmployeeIds = ref([]) // employees the signatory already had when the modal was opened
const permissionError = ref('')
const modalSignatory = reactive({
    id: null,
    signatory_name: "",
    order_no: 1,
    employee_ids: [],
    default_employee_ids: []
});
const errors = reactive({ signatory_name: "", order_no: "", employee_ids: "", default_employee_ids: "" });

// Power User editing: only "add employees" is allowed (name, order, default and removals are locked)
const limitedEdit = computed(() => isEdit.value && !isAdmin.value)
const canRemoveEmployee = (id) => isAdmin.value || !originalEmployeeIds.value.includes(id)

const clearErrors = () => {
    Object.assign(errors, { signatory_name: "", order_no: "", employee_ids: "", default_employee_ids: "" })
    permissionError.value = ''
}

// -------------------
// REAL-TIME VALIDATION
// -------------------
watch(() => modalSignatory.signatory_name, (val) => {
    const name = (val || '').trim()
    errors.signatory_name = !name
        ? ''
        : (signatoryNameExists(name, modalSignatory.id) ? 'This signatory name already exists.' : '')
})

watch(() => modalSignatory.order_no, (val) => {
    errors.order_no = getOrderError(val, modalSignatory.id)
})

watch(() => modalSignatory.default_employee_ids.length, (count) => {
    if (count) errors.default_employee_ids = ''
})

const canSave = computed(() => {
    if (isSaving.value) return false

    const name = (modalSignatory.signatory_name || '').trim()

    return !!name
        && modalSignatory.employee_ids.length > 0
        && modalSignatory.default_employee_ids.length > 0
        && !errors.signatory_name
        && !errors.order_no
})

// -------------------
// EMPLOYEES IN MODAL
// -------------------
const availableEmployees = computed(() =>
    employees.value.filter(e => !modalSignatory.employee_ids.includes(e.id))
)

// nothing marked as default yet -> the first one is
const ensureDefault = () => {
    if (!modalSignatory.default_employee_ids.length && modalSignatory.employee_ids.length) {
        modalSignatory.default_employee_ids = [modalSignatory.employee_ids[0]]
    }
}

// add every employee picked in the dropdown at the same time
const addEmployees = () => {
    newEmployeeIds.value.forEach(id => {
        if (!modalSignatory.employee_ids.includes(id)) modalSignatory.employee_ids.push(id)
    })

    ensureDefault()
    errors.employee_ids = ''
    errors.default_employee_ids = ''
    newEmployeeIds.value = []
}

const removeEmployee = (id) => {
    if (!canRemoveEmployee(id)) return

    modalSignatory.employee_ids = modalSignatory.employee_ids.filter(x => x !== id)
    modalSignatory.default_employee_ids = modalSignatory.default_employee_ids.filter(x => x !== id)
    ensureDefault()
}

// -------------------
// MODAL ACTIONS
// -------------------
const openAddModal = () => {
    if (!isAdmin.value) return

    isEdit.value = false;
    Object.assign(modalSignatory, {
        id: null,
        signatory_name: "",
        order_no: signatories.value.length + 1,
        employee_ids: [],
        default_employee_ids: []
    });
    originalEmployeeIds.value = [];
    newEmployeeIds.value = [];
    clearErrors();
    showModal.value = true;
};

const openEditModal = (signatory) => {
    if (!canEdit.value) return

    isEdit.value = true;
    Object.assign(modalSignatory, {
        id: signatory.id,
        signatory_name: signatory.signatory_name,
        order_no: signatory.order_no,
        employee_ids: assignedIds(signatory),
        default_employee_ids: defaultIds(signatory)
    });
    originalEmployeeIds.value = assignedIds(signatory);
    newEmployeeIds.value = [];
    clearErrors();
    showModal.value = true;
};

// -------------------
// SAVE
// -------------------
const saveSignatory = async () => {
    if (isSaving.value) return
    if (!isEdit.value && !isAdmin.value) return // only an Admin can add a signatory
    if (isEdit.value && !canEdit.value) return

    clearErrors()

    const signatory_name = (modalSignatory.signatory_name || '').trim()

    if (!signatory_name) {
        errors.signatory_name = "Signatory name is required."
        return
    }

    if (!modalSignatory.employee_ids.length) {
        errors.employee_ids = "Assign at least one employee."
        return
    }

    if (!modalSignatory.default_employee_ids.length) {
        errors.default_employee_ids = "Select at least one default employee."
        return
    }

    if (signatoryNameExists(signatory_name, modalSignatory.id)) {
        errors.signatory_name = "This signatory name already exists."
    }

    errors.order_no = getOrderError(modalSignatory.order_no, modalSignatory.id)

    if (errors.signatory_name || errors.order_no) return

    const payload = {
        signatory_name,
        order_no: Number(modalSignatory.order_no),
        employee_ids: modalSignatory.employee_ids,
        default_employee_ids: modalSignatory.default_employee_ids
    }

    try {
        isSaving.value = true

        if (isEdit.value) {
            await axios.put(`/api/signatories/${modalSignatory.id}`, payload)
        } else {
            await axios.post("/api/signatories", {
                ...payload,
                company_id: selectedCompany.value,
                company_location_id: selectedLocation.value
            })
        }

        await fetchData()
        showModal.value = false
    } catch (err) {
        if (err.response?.status === 422) {
            const backendErrors = err.response.data.errors || {}

            Object.keys(backendErrors).forEach(key => {
                const field = key.split('.')[0] // default_employee_ids.0 -> default_employee_ids
                if (field in errors) errors[field] = backendErrors[key][0]
            })

            // Server says duplicate but local list was stale -> refresh
            if (!Object.keys(backendErrors).length) await fetchData()
        } else if (err.response?.status === 403) {
            permissionError.value = err.response.data.message || 'You are not allowed to do this.'
        } else {
            console.error(err)
        }
    } finally {
        isSaving.value = false
    }
}

// -------------------
// DELETE (Admin only)
// -------------------
const deleteSignatory = async (signatory) => {
    if (isSaving.value || !isAdmin.value) return
    if (!confirm(`Delete "${signatory.signatory_name}"?`)) return

    try {
        isSaving.value = true
        await axios.delete(`/api/signatories/${signatory.id}`)
        await fetchData()
    } catch (err) {
        if (err.response?.status === 403) {
            alert(err.response.data.message || 'You are not allowed to delete signatories.')
        } else {
            console.error(err)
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

                <!-- Shown when the role changes while the page is open -->
                <div
                    v-if="accessNotice"
                    class="mx-6 mt-6 rounded-lg border border-amber-300 bg-amber-50 px-4 py-2 text-sm text-amber-800"
                >
                    {{ accessNotice }}
                </div>

                <!-- Company / Location -->
                <div class="px-6 pt-6 pb-3 grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="text-xs font-medium text-gray-500">Company</label>
                        <div class="mt-1">
                            <searchselect
                                v-model="selectedCompany"
                                :options="companies"
                                label-key="company_name"
                                placeholder="Search or select company"
                                empty-text="No company found."
                                :disabled="isReordering"
                            />
                        </div>
                    </div>

                    <div>
                        <label class="text-xs font-medium text-gray-500">Location</label>
                        <div class="mt-1">
                            <searchselect
                                v-model="selectedLocation"
                                :options="locations"
                                label-key="location"
                                placeholder="Search or select location"
                                empty-text="No location found."
                                :disabled="!selectedCompany || isReordering"
                            />
                        </div>
                    </div>
                </div>

                <!-- Header -->
                <div class="px-6 py-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-t">
                    <div class="flex flex-col gap-1">
                        <div class="flex items-center gap-3">
                            <h2 class="text-2xl font-bold text-gray-600">Signatories</h2>
                            <span
                                v-if="currentUser"
                                :class="['inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-medium ring-1 ring-inset', roleBadgeClass]"
                            >
                                {{ roleLabel }}
                            </span>
                        </div>
                        <p v-if="!isReady" class="text-sm text-gray-500">
                            Select a company and location to manage signatories
                        </p>
                    </div>

                    <!-- Admin only: Edit Order / Add Signatory -->
                    <div v-if="isReady && isAdmin" class="flex flex-col sm:flex-row gap-2 w-full sm:w-auto">
                        <template v-if="!isReordering">
                            <button
                                @click="startReorder"
                                :disabled="signatories.length < 2"
                                class="w-full sm:w-auto inline-flex items-center justify-center gap-2
                                       px-4 py-2 bg-white text-gray-700 text-sm font-medium border
                                       rounded-lg shadow-sm hover:bg-gray-50 transition
                                       disabled:opacity-50 disabled:cursor-not-allowed"
                            >
                                <ArrowsUpDownIcon class="w-4 h-4" />
                                Edit Order
                            </button>

                            <button
                                @click="openAddModal"
                                class="w-full sm:w-auto inline-flex items-center justify-center gap-2
                                       px-4 py-2 bg-blue-600 text-white text-sm font-medium
                                       rounded-lg shadow hover:bg-blue-700 transition"
                            >
                                <PlusIcon class="w-4 h-4" />
                                Add Signatory
                            </button>
                        </template>

                        <template v-else>
                            <button
                                @click="cancelReorder"
                                :disabled="isSavingOrder"
                                class="w-full sm:w-auto px-4 py-2 text-sm bg-gray-100 rounded-lg"
                            >
                                Cancel
                            </button>

                            <button
                                @click="saveOrder"
                                :disabled="isSavingOrder || !hasOrderChanges"
                                class="w-full sm:w-auto px-4 py-2 text-sm font-medium bg-green-600 text-white rounded-lg shadow
                                       hover:bg-green-700 transition disabled:opacity-50 disabled:cursor-not-allowed"
                            >
                                {{ isSavingOrder ? 'Saving...' : 'Save Order' }}
                            </button>
                        </template>
                    </div>
                </div>

                <!-- Nothing selected yet -->
                <div v-if="!isReady" class="border-t py-16 text-center text-sm text-gray-400">
                    Choose a company and a location above to view or create its signatories.
                </div>

                <template v-else>
                    <!-- Order checker (Admin only) -->
                    <div
                        v-if="isAdmin && hasOrderProblem && !isReordering"
                        class="mx-6 mb-4 flex items-start gap-3 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-800"
                    >
                        <ExclamationTriangleIcon class="w-5 h-5 shrink-0 mt-0.5" />
                        <div class="flex-1">
                            <p v-if="missingOrders.length">Missing order number: <b>{{ missingOrders.join(', ') }}</b></p>
                            <p v-if="duplicateOrders.length">Duplicate order number: <b>{{ duplicateOrders.join(', ') }}</b></p>
                        </div>
                        <button
                            @click="fixOrder"
                            class="px-3 py-1 text-xs bg-amber-600 text-white rounded-md hover:bg-amber-700"
                        >
                            Fix order
                        </button>
                    </div>

                    <!-- Reorder hint -->
                    <div
                        v-if="isReordering"
                        class="mx-6 mb-4 rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-800"
                    >
                        Drag the rows to change the order, then click <b>Save Order</b>.
                        <span v-if="orderSaveError" class="block mt-1 text-red-600">{{ orderSaveError }}</span>
                    </div>

                    <!-- Table -->
                    <div class="overflow-visible border-t">
                        <table class="min-w-full text-sm text-left">
                            <thead class="bg-gray-100 sticky top-0 z-10">
                                <tr class="text-gray-600 uppercase text-xs tracking-wide">
                                    <th v-if="isReordering" class="px-3 py-3 w-1"></th>
                                    <th class="px-6 py-3 w-1">Order</th>
                                    <th class="px-6 py-3">Signatory</th>
                                    <th class="px-6 py-3" :class="canEdit ? '' : 'w-1/2'">Employees</th>
                                    <th v-if="canEdit" class="px-6 py-3 w-1">
                                        <div class="flex justify-center">
                                            <Bars3Icon class="size-4" />
                                        </div>
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                <tr
                                    v-for="(signatory, i) in displayList"
                                    :key="signatory.id"
                                    :draggable="isReordering"
                                    @dragstart="onDragStart(i, $event)"
                                    @dragover.prevent="onDragOver(i)"
                                    @drop.prevent="onDrop(i)"
                                    @dragend="onDragEnd"
                                    class="transition"
                                    :class="[
                                        isReordering ? 'cursor-grab active:cursor-grabbing' : '',
                                        dragIndex === i ? 'opacity-40' : '',
                                        overIndex === i && dragIndex !== i ? 'bg-blue-50' : ''
                                    ]"
                                >
                                    <td v-if="isReordering" class="px-3 py-2 text-gray-400" title="Drag to reorder">
                                        <Bars3Icon class="w-4 h-4 mx-auto" />
                                    </td>
                                    <td class="px-6 py-2 font-medium text-gray-800">{{ signatory.order_no }}</td>
                                    <td class="px-6 py-2 font-medium text-gray-800">{{ signatory.signatory_name }}</td>

                                    <!-- Employees: inline searchable dropdown, preview of the PR dropdown -->
                                    <td class="px-6 py-2">
                                        <div v-if="signatory.employees.length" class="flex items-center gap-2">
                                            <div data-emp-dropdown @keydown.esc="closeDropdown">
                                                <button
                                                    type="button"
                                                    @click="toggleDropdown(signatory, $event)"
                                                    :disabled="isReordering"
                                                    title="Preview of the dropdown shown when creating a PR"
                                                    class="group inline-flex items-center gap-2 min-w-[13rem] max-w-[24rem]
                                                           pl-2 pr-2 py-1.5 rounded-lg text-sm font-medium text-gray-700
                                                           hover:bg-gray-100 transition
                                                           disabled:cursor-default disabled:hover:bg-transparent"
                                                    :class="openDropdownId === signatory.id ? 'bg-gray-100' : ''"
                                                >
                                                    <span class="flex flex-col items-start gap-1 text-left">
                                                        <span
                                                            v-for="emp in defaultEmployees(signatory)"
                                                            :key="emp.id"
                                                            class="inline-flex items-center gap-2 whitespace-nowrap"
                                                        >
                                                            {{ emp.employee_name }}
                                                            <span class="px-1.5 py-0.5 rounded-md text-[10px] font-medium bg-blue-50 text-blue-700 ring-1 ring-inset ring-blue-200">
                                                                Default
                                                            </span>
                                                        </span>
                                                        <span v-if="!defaultEmployees(signatory).length">
                                                            {{ signatory.employees[0].employee_name }}
                                                        </span>
                                                    </span>
                                                    <ChevronDownIcon
                                                        v-if="!isReordering"
                                                        class="w-4 h-4 ml-auto shrink-0 text-gray-400 group-hover:text-gray-600 transition-transform"
                                                        :class="openDropdownId === signatory.id ? 'rotate-180' : ''"
                                                    />
                                                </button>
                                            </div>

                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-medium
                                                         bg-gray-100 text-gray-500 whitespace-nowrap">
                                                {{ signatory.employees.length }} option{{ signatory.employees.length > 1 ? 's' : '' }}
                                            </span>
                                        </div>
                                        <span v-else class="text-gray-400">—</span>
                                    </td>

                                    <!-- Actions: Admin = edit + delete, Power User = edit (add employees only) -->
                                    <td v-if="canEdit" class="px-6 py-2 text-right">
                                        <div v-if="!isReordering" class="inline-flex items-center gap-1">
                                            <button
                                                @click="openEditModal(signatory)"
                                                class="inline-flex items-center justify-center p-2 rounded-md text-blue-600 hover:bg-blue-50"
                                                :title="isAdmin ? 'Edit' : 'Add employees'"
                                            >
                                                <PencilSquareIcon class="w-4 h-4" />
                                            </button>

                                            <button
                                                v-if="isAdmin"
                                                @click="deleteSignatory(signatory)"
                                                :disabled="isSaving"
                                                class="inline-flex items-center justify-center p-2 rounded-md text-red-600 hover:bg-red-50
                                                       disabled:opacity-50 disabled:cursor-not-allowed"
                                                title="Delete"
                                            >
                                                <TrashIcon class="w-4 h-4" />
                                            </button>
                                        </div>
                                    </td>
                                </tr>

                                <tr v-if="!loading && displayList.length === 0">
                                    <td :colspan="columnCount" class="py-10 text-center text-gray-500">
                                        No signatories found.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                </template>
            </div>
        </section>

        <!-- Add / Edit Modal (teleported to <body> so the navbar can't overlap it) -->
        <Teleport to="body">
        <modal v-model="showModal">
            <template #title>
                {{ !isEdit ? 'Add Signatory' : (limitedEdit ? 'Add Employees' : 'Edit Signatory') }}
            </template>

            <template #close-icon>
                <XMarkIcon class="w-5 h-5" />
            </template>

            <div class="flex flex-col gap-4">
                <p
                    v-if="limitedEdit"
                    class="rounded-lg bg-blue-50 border border-blue-200 px-3 py-2 text-xs text-blue-800"
                >
                    You can only add employees to this signatory.
                </p>

                <div>
                    <label class="text-sm font-medium">Signatory Name <span class="text-red-500">*</span></label>
                    <input
                        v-model="modalSignatory.signatory_name"
                        :disabled="limitedEdit"
                        :class="['mt-1 w-full border rounded-lg px-3 py-2 text-sm disabled:bg-gray-100 disabled:text-gray-500 disabled:cursor-not-allowed', errors.signatory_name ? 'input-error' : '']"
                        placeholder="e.g. Prepared By"
                    />
                    <span v-if="errors.signatory_name" class="text-red-500 text-xs">
                        {{ errors.signatory_name }}
                    </span>
                </div>

                <div>
                    <label class="text-sm font-medium">Order / Default Position <span class="text-red-500">*</span></label>
                    <input
                        type="number"
                        min="1"
                        v-model.number="modalSignatory.order_no"
                        :disabled="limitedEdit"
                        :class="['mt-1 w-24 block border rounded-lg px-3 py-2 text-sm disabled:bg-gray-100 disabled:text-gray-500 disabled:cursor-not-allowed', errors.order_no ? 'input-error' : '']"
                    />
                    <span v-if="errors.order_no" class="text-red-500 text-xs">
                        {{ errors.order_no }}
                    </span>
                </div>

                <div>
                    <label class="text-sm font-medium">Employees <span class="text-red-500">*</span> <span v-if="modalSignatory.employee_ids.length" class="text-xs text-gray-400 font-normal">({{ modalSignatory.employee_ids.length }} assigned, {{ modalSignatory.default_employee_ids.length }} default)</span></label>
                    <p class="text-xs text-gray-400">You can tick more than one default.</p>

                    <div class="mt-1 flex flex-col gap-1 max-h-60 overflow-y-auto pr-1">
                        <div
                            v-for="id in modalSignatory.employee_ids"
                            :key="id"
                            class="flex items-center gap-2 px-3 py-2 border rounded-lg text-sm"
                        >
                            <span>{{ employeeName(id) }}</span>

                            <label
                                class="ml-auto flex items-center gap-1 text-xs text-gray-500"
                                :class="limitedEdit ? 'cursor-not-allowed opacity-60' : 'cursor-pointer'"
                            >
                                <input
                                    type="checkbox"
                                    :value="id"
                                    :disabled="limitedEdit"
                                    v-model="modalSignatory.default_employee_ids"
                                />
                                Default
                            </label>

                            <button
                                v-if="canRemoveEmployee(id)"
                                @click="removeEmployee(id)"
                                class="ml-2 text-red-500 hover:text-red-700"
                                title="Remove"
                            >
                                <XMarkIcon class="w-4 h-4" />
                            </button>
                        </div>

                        <p v-if="!modalSignatory.employee_ids.length" class="text-xs text-gray-400">
                            No employees assigned yet.
                        </p>
                    </div>

                    <div class="mt-2 flex gap-2 items-start">
                        <div class="flex-1">
                            <searchselect
                                v-model="newEmployeeIds"
                                :options="availableEmployees"
                                label-key="employee_name"
                                multiple
                                placeholder="Search or select employees"
                                empty-text="No employee found."
                            />
                        </div>
                        <button
                            @click="addEmployees"
                            :disabled="!newEmployeeIds.length"
                            class="px-3 py-2 bg-green-600 text-white rounded-lg text-sm whitespace-nowrap disabled:opacity-50 disabled:cursor-not-allowed"
                        >
                            Add{{ newEmployeeIds.length ? ` (${newEmployeeIds.length})` : '' }}
                        </button>
                    </div>

                    <span v-if="errors.employee_ids" class="text-red-500 text-xs block">{{ errors.employee_ids }}</span>
                    <span v-else-if="errors.default_employee_ids" class="text-red-500 text-xs block">{{ errors.default_employee_ids }}</span>
                </div>

                <span v-if="permissionError" class="text-red-500 text-xs block">{{ permissionError }}</span>
            </div>

            <template #footer>
                <div class="flex justify-end gap-2 w-full">
                    <button
                        @click="showModal = false"
                        class="px-4 py-2 text-sm bg-gray-100 rounded-lg"
                        :disabled="isSaving"
                    >
                        Cancel
                    </button>

                    <button
                        @click="saveSignatory"
                        class="px-4 py-2 text-sm bg-blue-600 text-white rounded-lg disabled:opacity-50 disabled:cursor-not-allowed"
                        :disabled="isSaving || !canSave"
                    >
                        {{ isSaving ? 'Saving...' : 'Save' }}
                    </button>
                </div>
            </template>
        </modal>
        </Teleport>

        <!-- Employee dropdown panel (teleported + fixed so it always opens below and is never clipped) -->
        <Teleport to="body">
            <div
                v-if="openSignatory"
                data-emp-dropdown
                @keydown.esc="closeDropdown"
                class="fixed z-50 w-72 rounded-xl bg-white shadow-xl ring-1 ring-black/5 overflow-hidden"
                :style="{ top: dropdownPos.top + 'px', left: dropdownPos.left + 'px' }"
            >
                <div class="relative border-b border-gray-100">
                    <MagnifyingGlassIcon class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                    <input
                        v-focus
                        v-model="dropdownSearch"
                        type="text"
                        placeholder="Search employee"
                        class="w-full pl-9 pr-3 py-2.5 text-sm bg-transparent border-0 outline-none ring-0
                               focus:ring-0 focus:outline-none shadow-none placeholder-gray-400"
                    />
                </div>

                <ul class="overflow-y-auto p-1" :style="{ maxHeight: dropdownPos.maxHeight + 'px' }">
                    <li v-for="emp in filteredOptions(openSignatory)" :key="emp.id">
                        <div
                            class="w-full flex items-center gap-2 px-3 py-2 rounded-lg text-sm text-left cursor-default select-none"
                            :class="isDefault(emp) ? 'bg-blue-50 text-blue-700' : 'text-gray-700'"
                        >
                            <span class="truncate">{{ employeeLabel(emp) }}</span>
                        </div>
                    </li>

                    <li v-if="!filteredOptions(openSignatory).length" class="px-3 py-4 text-center text-xs text-gray-400">
                        No employee found.
                    </li>
                </ul>
            </div>
        </Teleport>
    </navigation>
</template>