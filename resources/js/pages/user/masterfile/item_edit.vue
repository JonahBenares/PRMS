<script setup>
import { ref, computed, watch, onMounted, nextTick } from "vue";
import { useRoute, useRouter } from "vue-router";
import axios from "axios";
import { XMarkIcon, PlusIcon, ChevronDownIcon } from "@heroicons/vue/24/solid";
import navigation from "@/components/layouts/navigation.vue";
import pageCard from "@/components/card.vue";
import { useRole } from "@/composables/useRole";

const route = useRoute();
const router = useRouter();
const itemId = ref(route.params.id || null);
const goBack = () => router.push("/masterfile/items");

/* ------------------- ACCESS CHECK ------------------- */
// admin: everything. power user: view + add variants. user: view only.
const { isAdmin, canAdd, status, refreshRole } = useRole();
const canAddItems = computed(() => canAdd("items"));

/* ------------------- STATE ------------------- */
const itemCode = ref("");
const itemDescription = ref("");
const subCategoryName = ref("");
const categoryName = ref("");
const subCategoryId = ref(null);
const itemRemarks = ref("");
const itemDeleteOn = ref(null);
const originalItem = ref({ description: "", subCategoryId: null });

// 0 = pending, 1 = approved, 2 = declined
const itemStatus = ref(1);
const itemPending = computed(() => itemStatus.value === 0);
const itemApproved = computed(() => itemStatus.value === 1);
const itemDeclined = computed(() => itemStatus.value === 2);

const variants = ref([]);
const isSaving = ref(false);
const isProcessing = ref(false);
let variantUid = 0;

/* ------------------- VARIANT FIELDS ------------------- */
const fieldDefs = [
	{ key: "partNo", label: "Part No" },
	{ key: "partNoSemt", label: "Part No SEMT" },
	{ key: "partNoNkk", label: "Part No NKK" },
	{ key: "partNoNiigata", label: "Part No Niigata" },
	{ key: "type", label: "Type" },
	{ key: "model", label: "Model" },
	{ key: "size", label: "Size" },
	{ key: "color", label: "Color" },
	{ key: "material", label: "Material", span: "md:col-span-2" },
	{ key: "rating", label: "Rating", span: "md:col-span-2" }
];

const textKeys = [...fieldDefs.map(f => f.key), "otherSpecs"];

// Type and Model may also repeat between two colored variants when the colors differ
const colorScopedFields = ["type", "model"];

const imgUrl = (name, stamp) => (name ? `/storage/items/${name}?v=${Date.parse(stamp) || 0}` : "");
const clean = (val) => (val || "").toString().trim();
const norm = (val) => clean(val).toLowerCase();

// do two variants clash on this field? (empty values never clash)
const clashes = (a, b, field) => {
	const val = norm(a[field]);
	if (!val || val !== norm(b[field])) return false;

	const colorA = norm(a.color);
	const colorB = norm(b.color);

	// one has a color and the other doesn't: they may share the same details
	if (!colorA !== !colorB) return false;

	return colorScopedFields.includes(field) ? colorA === colorB : true;
};

const dupMessage = (field) =>
	colorScopedFields.includes(field)
		? "Already exists. Allowed only with a different color."
		: "Already used in another variant of this item.";

/* ------------------- ITEM EDITING (admin + pending only) ------------------- */
const canEditItem = computed(() => isAdmin.value && itemPending.value);

const subCategories = ref([]);
const subCategorySearch = ref("");
const showDropdown = ref(false);

const filteredSubCategories = computed(() => {
	const q = subCategorySearch.value.trim().toLowerCase();
	// current selection in the box: list everything so it can be switched
	if (!q || q === subCategoryName.value.toLowerCase()) return subCategories.value;
	return subCategories.value.filter(s => s.sub_cat_name.toLowerCase().includes(q));
});

const selectSubCategory = (sub) => {
	subCategoryId.value = sub.id;
	subCategoryName.value = sub.sub_cat_name;
	categoryName.value = sub.category_name;
	subCategorySearch.value = sub.sub_cat_name;
	showDropdown.value = false;
};

watch(subCategorySearch, (val) => {
	if (val !== subCategoryName.value) {
		subCategoryId.value = null;
		subCategoryName.value = "";
		categoryName.value = "";
	}
});

watch(canEditItem, async (allowed) => {
	if (!allowed || subCategories.value.length) return;

	try {
		subCategories.value = (await axios.get("/api/subcategories")).data;
	} catch (error) {
		console.error("Error loading subcategories:", error);
	}
});

const descriptionExists = ref(false);
const checkingDescription = ref(false);
let descTimer = null;

watch(itemDescription, (val) => {
	clearTimeout(descTimer);
	descriptionExists.value = false;
	checkingDescription.value = false;

	const q = val.trim();
	if (!canEditItem.value || !q || q === originalItem.value.description) return;

	checkingDescription.value = true;
	descTimer = setTimeout(async () => {
		try {
			const res = await axios.get("/api/items/check_description", {
				params: { description: q, exclude_id: itemId.value }
			});
			if (itemDescription.value.trim() === q) descriptionExists.value = !!res.data.exists;
		} catch (error) {
			console.error("Error checking description:", error);
		} finally {
			if (itemDescription.value.trim() === q) checkingDescription.value = false;
		}
	}, 400);
});

const itemChanged = computed(() =>
	canEditItem.value && (
		itemDescription.value.trim() !== originalItem.value.description ||
		subCategoryId.value !== originalItem.value.subCategoryId
	)
);

const itemValid = computed(() =>
	!itemChanged.value || (
		!!itemDescription.value.trim() && !!subCategoryId.value &&
		!descriptionExists.value && !checkingDescription.value
	)
);

/* ------------------- LOAD ------------------- */
const loadItem = async () => {
	const { data: item } = await axios.get(`/api/items/${itemId.value}`);

	itemStatus.value = Number(item.is_approved) || 0;
	itemRemarks.value = item.remarks || "";
	itemDeleteOn.value = item.delete_on;
	itemCode.value = item.item_code;
	categoryName.value = item.category_name;
	subCategoryName.value = item.sub_cat_name;
	subCategorySearch.value = item.sub_cat_name;
	subCategoryId.value = Number(item.sub_cat_id);
	originalItem.value = {
		description: (item.item_description || "").trim(),
		subCategoryId: Number(item.sub_cat_id)
	};
	itemDescription.value = originalItem.value.description;

	variants.value = item.item_variants.map(v => {
		const row = {
			uid: ++variantUid,
			id: v.id,
			expanded: false,
			variant_item_code: v.variant_item_code,
			partNo: v.part_no || "",
			partNoSemt: v.part_no_semt || "",
			partNoNkk: v.part_no_nkk || "",
			partNoNiigata: v.part_no_niigata || "",
			type: v.type || "",
			model: v.model || "",
			size: v.size || "",
			color: v.color || "",
			material: v.material || "",
			rating: v.rating || "",
			otherSpecs: v.other_specs || "",
			images: [v.img1, v.img2, v.img3].map(name => ({
				url: imgUrl(name, v.updated_at),
				hadImage: !!name,
				removed: false
			})),
			status: Number(v.is_approved) || 0,
			remarks: v.remarks || "",
			deleteOn: v.delete_on,
			isNew: false
		};

		row.original = Object.fromEntries(textKeys.map(k => [k, row[k]]));
		return row;
	});
};

onMounted(async () => {
	await refreshRole();
	if (status.value === "unauthenticated") return router.replace("/");
	if (!itemId.value) return;

	try {
		await loadItem();
	} catch (error) {
		console.error(error);
		alert("Failed to load item");
		goBack();
	}
});

/* ------------------- VARIANT STATUS ------------------- */
const isPendingVariant = (v) => !v.isNew && v.status === 0;
const isDeclinedVariant = (v) => !v.isNew && v.status === 2;

// declined = nobody can edit; saved = admin only
const isLocked = (v) =>
	itemDeclined.value || isDeclinedVariant(v) || (!v.isNew && !isAdmin.value);

const pendingVariantCount = computed(() => variants.value.filter(isPendingVariant).length);
const needsApproval = computed(() =>
	!itemDeclined.value && (itemPending.value || pendingVariantCount.value > 0)
);
const canAddVariant = computed(() =>
	!itemDeclined.value && canAddItems.value && (isAdmin.value || itemApproved.value)
);

/* ------------------- ADD / REMOVE VARIANTS ------------------- */
// preview only: the server assigns the final code
const resequenceNew = () => {
	let seq = Math.max(0, ...variants.value
		.filter(v => !v.isNew)
		.map(v => parseInt(v.variant_item_code.split("-").pop(), 10) || 0));

	variants.value.filter(v => v.isNew).forEach(v => {
		v.variant_item_code = `${itemCode.value}-${String(++seq).padStart(3, "0")}`;
	});
};

const addVariant = () => {
	if (!canAddVariant.value) return;
	variants.value.forEach(v => (v.expanded = false));

	const uid = ++variantUid;
	variants.value.push({
		uid,
		id: null,
		expanded: true,
		variant_item_code: "",
		...Object.fromEntries(textKeys.map(k => [k, ""])),
		images: [0, 1, 2].map(() => ({ url: "", hadImage: false, removed: false })),
		status: 0,
		isNew: true
	});
	resequenceNew();

	nextTick(() => {
		document.getElementById(`variant-${uid}`)?.scrollIntoView({ behavior: "smooth", block: "nearest" });
	});
};

const deleteVariant = (index) => {
	if (!variants.value[index].isNew) return;
	variants.value.splice(index, 1);
	resequenceNew();
};

const allExpanded = computed(() =>
	variants.value.length > 0 && variants.value.every(v => v.expanded)
);

const toggleAll = () => {
	const open = !allExpanded.value;
	variants.value.forEach(v => (v.expanded = open));
};

/* ------------------- CHANGE TRACKING ------------------- */
const fieldChanged = (v, key) => !v.isNew && clean(v[key]) !== clean(v.original?.[key]);
const isTextChanged = (v) => !v.isNew && textKeys.some(k => fieldChanged(v, k));
const isEdited = (v) => isTextChanged(v) || (!v.isNew && v.images.some(i => i.file || i.removed));

const editedVariants = computed(() => variants.value.filter(v => !isLocked(v) && isEdited(v)));
const hasNewVariants = computed(() => variants.value.some(v => v.isNew));
const hasChanges = computed(() =>
	itemChanged.value || hasNewVariants.value || editedVariants.value.length > 0
);

// pending item or edited pending variant = Save & Approve, anything else = Save Changes
const editedPending = computed(() => editedVariants.value.filter(isPendingVariant));
const showSaveAndApprove = computed(() =>
	isAdmin.value && (itemPending.value || editedPending.value.length > 0)
);

const isVariantEmpty = (v) => !textKeys.some(k => clean(v[k]) !== "");
const needsCheck = (v) => v.isNew || isTextChanged(v);

/* ------------------- DUPLICATE CHECK ------------------- */
// only new variants and edited fields get flagged; declined values are free to request again
const duplicateFieldMap = computed(() =>
	variants.value.map((v, i) => new Set(
		textKeys.filter((field) => {
			if (isDeclinedVariant(v)) return false;

			// changing the color can create a clash on any field
			const touched = fieldChanged(v, field) || fieldChanged(v, "color");
			if (!v.isNew && !touched) return false;

			return variants.value.some((o, j) =>
				j !== i && !isDeclinedVariant(o) && clashes(v, o, field));
		})
	))
);

const isDup = (index, field) => !!duplicateFieldMap.value[index]?.has(field);
const variantHasDuplicate = (index) => (duplicateFieldMap.value[index]?.size || 0) > 0;

const isValid = computed(() =>
	itemValid.value &&
	!variants.value.some(v => needsCheck(v) && isVariantEmpty(v)) &&
	!duplicateFieldMap.value.some(s => s.size > 0)
);

const canSave = computed(() => hasChanges.value && isValid.value && !isSaving.value);

/* ------------------- IMAGES ------------------- */
const handleFileUpload = (e, variant, imgIndex) => {
	const file = e.target.files[0];
	if (!file || isLocked(variant)) return;

	const img = variant.images[imgIndex];
	img.file = file;
	img.url = URL.createObjectURL(file);
	img.removed = false;
	e.target.value = "";
};

const removeImage = (variant, imgIndex) => {
	if (isLocked(variant)) return;

	const img = variant.images[imgIndex];
	img.url = "";
	delete img.file;
	img.removed = !variant.isNew && img.hadImage;
};

/* ------------------- SAVE ------------------- */
const multipart = { headers: { "Content-Type": "multipart/form-data" } };

const variantForm = (list) => {
	const form = new FormData();

	list.forEach((v, i) => {
		if (!v.isNew) form.append(`variants[${i}][id]`, v.id);
		textKeys.forEach(k => form.append(`variants[${i}][${k}]`, clean(v[k])));

		v.images.forEach((img, idx) => {
			if (img.file) form.append(`variants[${i}][images][${idx}]`, img.file);
			else if (img.removed) form.append(`variants[${i}][remove][${idx}]`, "1");
		});
	});

	return form;
};

// item first, then existing variants, then new ones. Returns the server message for new variants.
const persist = async () => {
	if (itemChanged.value) {
		await axios.post(`/api/items/${itemId.value}/update-item`, {
			sub_category_id: subCategoryId.value,
			item_description: itemDescription.value.trim()
		});
	}

	if (editedVariants.value.length) {
		await axios.post(`/api/items/${itemId.value}/update-variants`,
			variantForm(editedVariants.value), multipart);
	}

	const added = variants.value.filter(v => v.isNew);
	if (added.length) {
		const res = await axios.post(`/api/items/${itemId.value}/variants`, variantForm(added), multipart);
		return res.data.message;
	}
};

const saveChanges = async () => {
	if (!canSave.value) return;

	try {
		isSaving.value = true;
		const message = await persist();
		if (!isAdmin.value && message) alert(message);
		await loadItem();
	} catch (error) {
		console.error(error);
		// keep the form as typed so it can be corrected and saved again
		alert(error.response?.data?.message || "Failed to save changes");
	} finally {
		isSaving.value = false;
	}
};

/* ------------------- APPROVE / DECLINE (admin only) ------------------- */
const declining = ref(null);   // { url, title }
const declineReason = ref("");

const post = async (url, body = {}) => {
	await axios.post(url, body);
	declineReason.value = "";
	declining.value = null;
	await loadItem();
};

// saves any pending edits first, then approves
const approve = async (url, confirmText) => {
	if (!isAdmin.value || isProcessing.value || !isValid.value) return;
	if (!confirm(hasChanges.value ? `Save your changes. ${confirmText}` : confirmText)) return;

	try {
		isProcessing.value = true;
		if (hasChanges.value) {
			await persist();
			// reload so a failed approval can't save the same new variants twice
			await loadItem();
		}
		await post(url);
	} catch (error) {
		console.error(error);
		alert(error.response?.data?.message || "Failed to approve");
	} finally {
		isProcessing.value = false;
	}
};

const approveItem = () =>
	approve(`/api/items/${itemId.value}/approve`, "Approve this item and its pending variants?");

const approveVariant = (v) =>
	approve(`/api/items/${itemId.value}/variants/${v.id}/approve`, `Approve variant ${v.variant_item_code}?`);

// item already approved: save, then approve only the pending variants that were edited
const saveAndApprove = async () => {
	if (itemPending.value) return approveItem();
	if (!isAdmin.value || !isValid.value || isProcessing.value) return;

	const list = [...editedPending.value];
	const codes = list.map(v => v.variant_item_code).join(", ");
	if (!confirm(`Save your changes and approve ${codes}?`)) return;

	try {
		isProcessing.value = true;
		await persist();
		await loadItem();
		for (const v of list) {
			await axios.post(`/api/items/${itemId.value}/variants/${v.id}/approve`);
		}
		await loadItem();
	} catch (error) {
		console.error(error);
		alert(error.response?.data?.message || "Failed to save and approve");
		if (!hasChanges.value) await loadItem();
	} finally {
		isProcessing.value = false;
	}
};

const declineItem = () => {
	declineReason.value = "";
	declining.value = {
		url: `/api/items/${itemId.value}/decline`,
		title: `Decline item ${itemCode.value} and all its variants`
	};
};

const declineVariant = (v) => {
	declineReason.value = "";
	declining.value = {
		url: `/api/items/${itemId.value}/variants/${v.id}/decline`,
		title: `Decline variant ${v.variant_item_code}`
	};
};

const submitDecline = async () => {
	const remarks = declineReason.value.trim();
	if (!remarks || isProcessing.value) return;

	try {
		isProcessing.value = true;
		await post(declining.value.url, { remarks });
	} catch (error) {
		console.error(error);
		alert(error.response?.data?.message || "Failed to decline");
	} finally {
		isProcessing.value = false;
	}
};

// date a declined record will be permanently deleted
const deleteDate = (date) =>
	date
		? new Date(date).toLocaleDateString("en-US", { month: "short", day: "numeric", year: "numeric" })
		: "1 week after it was declined";

/* ------------------- LIVE ROLE CHANGES ------------------- */
watch(status, (state) => {
	if (state === "unauthenticated") router.replace("/");
});

// lost a permission: discard unsaved changes and reload
watch([isAdmin, canAddItems], ([admin, add], [wasAdmin, couldAdd]) => {
	if (status.value !== "ok") return;

	if ((wasAdmin && !admin) || (couldAdd && !add)) {
		declining.value = null;
		loadItem().catch(console.error);
	}
});
</script>

<template>
	<navigation>
		<pageCard v-if="status === 'ok'">

			<!-- HEADER -->
			<div class="flex items-center justify-between mb-6 flex-wrap gap-3">
				<div>
					<h2 class="text-2xl font-bold text-gray-800">
						{{ isAdmin ? 'View / Edit Item' : canAddItems ? 'View Item / Add Variants' : 'View Item' }}
					</h2>
					<p class="text-sm text-gray-500">
						{{ isAdmin
							? 'Edit variants, update photos and add new variants'
							: canAddItems
								? 'You can add new variants. They will be reviewed by an admin.'
								: 'View only' }}
					</p>
				</div>

				<div class="flex items-center gap-2">
					<template v-if="isAdmin && itemPending">
						<button @click="declineItem" :disabled="hasChanges || isProcessing || isSaving"
							:title="hasChanges ? 'Save & Approve or reload to discard changes first' : ''"
							class="px-4 py-2 text-sm font-medium text-white bg-red-600 rounded-lg hover:bg-red-700 disabled:opacity-50 disabled:cursor-not-allowed">
							Decline
						</button>
						<button v-if="!hasChanges" @click="approveItem" :disabled="!isValid || isProcessing || isSaving"
							class="px-4 py-2 text-sm font-medium text-white bg-green-600 rounded-lg hover:bg-green-700 disabled:opacity-50 disabled:cursor-not-allowed">
							{{ isProcessing ? 'Please wait...' : 'Approve' }}
						</button>
					</template>

					<button @click="goBack"
						class="flex items-center px-4 py-2 text-sm border rounded-lg hover:bg-gray-100 transition">
						← Back to List
					</button>
				</div>
			</div>

			<div v-if="itemDeclined" class="mb-6 text-xs font-normal text-red-800 bg-red-50 border border-red-200 rounded-lg px-3 py-2 whitespace-normal">
				<p class="break-words"><strong>Reason for Decline:</strong> {{ itemRemarks || 'No reason given.' }}</p>
				<p class="mt-0.5">
					It will be permanently deleted on <strong>{{ deleteDate(itemDeleteOn) }}</strong> and cannot be restored.
					<template v-if="canAddItems">You can request a new item.</template>
				</p>
			</div>

			<div v-else-if="needsApproval"
				class="mb-6 text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-4 py-3">
				<template v-if="itemPending">This item is <strong>pending approval</strong>.</template>
				<template v-else>
					<strong>{{ pendingVariantCount }}</strong>
					variant{{ pendingVariantCount === 1 ? '' : 's' }} pending approval.
				</template>
				<template v-if="isAdmin && itemPending"> You can edit the details below before approving.</template>
			</div>

			<!-- ITEM INFO -->
			<div class="bg-gray-50 border rounded-xl p-5 mb-6">
				<h3 class="font-semibold text-gray-700 mb-4">Item Information</h3>

				<div class="grid md:grid-cols-3 gap-4">
					<div>
						<label class="form-label">Item Code</label>
						<input class="form-input bg-gray-100 font-semibold" :value="itemCode" readonly />
					</div>

					<div class="relative">
						<label class="form-label">Sub Category</label>
						<template v-if="canEditItem">
							<input v-model="subCategorySearch" @focus="showDropdown = true" @click="showDropdown = true"
								@input="showDropdown = true" @blur="showDropdown = false" autocomplete="off"
								placeholder="Search sub category..."
								:class="['form-input', !subCategoryId ? '!border-red-500 !bg-red-50' : '']" />

							<div v-if="showDropdown"
								class="absolute z-20 mt-1 w-full bg-white border rounded-lg shadow-lg max-h-56 overflow-y-auto">
								<div v-if="!filteredSubCategories.length" class="px-3 py-2 text-sm text-gray-400">
									No matches found.
								</div>
								<div v-for="sub in filteredSubCategories" :key="sub.id"
									@mousedown.prevent="selectSubCategory(sub)"
									class="px-3 py-2 text-sm cursor-pointer hover:bg-blue-50 text-gray-800">
									{{ sub.sub_cat_name }}
								</div>
							</div>
						</template>
						<input v-else class="form-input bg-gray-100" :value="subCategoryName" readonly />
					</div>

					<div>
						<label class="form-label">Category</label>
						<input class="form-input bg-gray-100" :value="categoryName" readonly />
					</div>
				</div>

				<div class="mt-4">
					<label class="form-label">Item Description</label>
					<input v-model="itemDescription" :readonly="!canEditItem"
						:class="['form-input', !canEditItem ? 'bg-gray-100' : '',
							(descriptionExists || !itemDescription.trim()) ? '!border-red-500 !bg-red-50' : '']" />
					<p v-if="checkingDescription" class="text-xs text-gray-400 mt-1">Checking...</p>
					<p v-else-if="descriptionExists" class="text-xs text-red-600 mt-1">
						This item description already exists.
					</p>
				</div>
			</div>

			<!-- VARIANTS -->
			<div class="flex justify-between items-center mb-3">
				<h3 class="text-lg font-semibold text-gray-800">
					Variants
					<span class="text-xs font-normal text-gray-500 ml-1">({{ variants.length }} total)</span>
				</h3>

				<div class="flex items-center gap-2">
					<button v-if="variants.length > 1" @click="toggleAll"
						class="px-3 py-2 text-sm border rounded-lg hover:bg-gray-100 transition">
						{{ allExpanded ? 'Collapse all' : 'Expand all' }}
					</button>
					<button v-if="canAddItems" @click="addVariant" :disabled="!canAddVariant"
						class="btn-primary disabled:opacity-50 disabled:cursor-not-allowed">
						<PlusIcon class="w-4 h-4 mr-1" />
						Add Variant
					</button>
				</div>
			</div>

			<p v-if="canAddItems && !canAddVariant" class="text-xs text-gray-400 mb-3">
				{{ itemDeclined
					? "This item was declined, so variants can't be added."
					: 'You can add variants once an admin approves this item.' }}
			</p>

			<div class="space-y-3">
				<div v-for="(variant, index) in variants" :key="variant.uid" :id="`variant-${variant.uid}`"
					:class="['bg-white border border-l-4 border-l-blue-600 rounded-xl shadow-sm overflow-hidden',
						variantHasDuplicate(index) ? 'ring-2 ring-red-300' : '']">

					<div @click="variant.expanded = !variant.expanded"
						class="flex items-center gap-3 px-4 py-3 cursor-pointer select-none transition bg-blue-50 hover:bg-blue-100">

						<ChevronDownIcon
							:class="['w-4 h-4 shrink-0 text-blue-700 transition-transform', variant.expanded ? 'rotate-180' : '']" />
						<span class="w-7 h-7 rounded-full bg-blue-600 text-white text-xs font-bold flex items-center justify-center shrink-0">
							{{ index + 1 }}
						</span>
						<span class="text-xs border border-blue-200 bg-white text-blue-700 rounded px-2 py-0.5 font-medium shrink-0">
							{{ variant.variant_item_code }}
						</span>
						<span v-if="isPendingVariant(variant)"
							class="text-xs bg-amber-100 text-amber-700 rounded px-2 py-0.5">Pending</span>
						<span v-if="isDeclinedVariant(variant)"
							class="text-xs bg-red-100 text-red-700 rounded px-2 py-0.5">Declined</span>

						<div class="ml-auto flex items-center gap-2 shrink-0">
							<template v-if="isAdmin && isPendingVariant(variant) && !itemDeclined">
								<button @click.stop="declineVariant(variant)" :disabled="hasChanges || isProcessing || isSaving"
									:title="hasChanges ? 'Save & Approve or reload to discard changes first' : 'Decline this variant'"
									class="text-xs font-medium text-white bg-red-600 rounded px-2 py-0.5 hover:bg-red-700 disabled:opacity-50 disabled:cursor-not-allowed">
									Decline
								</button>
								<button v-if="itemApproved && !hasChanges" @click.stop="approveVariant(variant)"
									:disabled="!isValid || isProcessing || isSaving"
									class="text-xs font-medium text-white bg-green-600 rounded px-2 py-0.5 hover:bg-green-700 disabled:opacity-50 disabled:cursor-not-allowed">
									Approve
								</button>
							</template>

							<span v-if="variant.isNew" class="text-xs bg-green-100 text-green-700 rounded px-2 py-0.5">New</span>
							<span v-if="!isLocked(variant) && isEdited(variant)"
								class="text-xs bg-blue-600 text-white rounded px-2 py-0.5">Edited</span>
							<span v-if="variantHasDuplicate(index)"
								class="text-xs bg-red-100 text-red-700 rounded px-2 py-0.5">Duplicate</span>

							<button v-if="variant.isNew" @click.stop="deleteVariant(index)"
								class="text-red-600 hover:bg-red-100 p-1.5 rounded">
								<XMarkIcon class="w-5 h-5" />
							</button>
						</div>
					</div>

					<!-- reason is visible even when the card is collapsed -->
					<div v-if="isDeclinedVariant(variant) && !itemDeclined" class="px-4 pt-3 pb-1">
						<div class="text-xs font-normal text-red-800 bg-red-50 border border-red-200 rounded-lg px-3 py-2 whitespace-normal">
							<p class="break-words"><strong>Reason for Decline:</strong> {{ variant.remarks || 'No reason given.' }}</p>
							<p class="mt-0.5">
								It will be permanently deleted on <strong>{{ deleteDate(variant.deleteOn) }}</strong> and cannot be restored.
								<template v-if="canAddItems">You can request a new variant.</template>
							</p>
						</div>
					</div>

					<div v-if="variant.expanded" class="p-4 space-y-4">
						<p v-if="needsCheck(variant) && isVariantEmpty(variant)" class="text-xs text-amber-600">
							Fill in at least one field to save this variant.
						</p>
						<p v-if="canAddItems && !isAdmin && !variant.isNew" class="text-xs text-gray-400">
							Only an admin can edit existing variants.
						</p>

						<div class="grid grid-cols-2 md:grid-cols-4 gap-3">
							<div v-for="f in fieldDefs" :key="f.key" :class="f.span">
								<label :class="['form-label', isDup(index, f.key) ? '!text-red-600' : '']">{{ f.label }}</label>
								<input v-model="variant[f.key]" :disabled="isLocked(variant)"
									:class="['form-input',
										isLocked(variant) ? 'bg-gray-100 cursor-not-allowed' : '',
										fieldChanged(variant, f.key) ? 'ring-1 ring-blue-300 !border-blue-400' : '',
										isDup(index, f.key) ? '!border-red-500 !bg-red-50 ring-1 ring-red-300' : '']" />
								<p v-if="isDup(index, f.key)" class="text-xs text-red-600 mt-1">{{ dupMessage(f.key) }}</p>
							</div>
						</div>

						<div class="grid md:grid-cols-2 gap-4">
							<div>
								<label :class="['form-label', isDup(index, 'otherSpecs') ? '!text-red-600' : '']">Other Specs</label>
								<textarea v-model="variant.otherSpecs" rows="4" :disabled="isLocked(variant)"
									:class="['form-input',
										isLocked(variant) ? 'bg-gray-100 cursor-not-allowed' : '',
										fieldChanged(variant, 'otherSpecs') ? 'ring-1 ring-blue-300 !border-blue-400' : '',
										isDup(index, 'otherSpecs') ? '!border-red-500 !bg-red-50 ring-1 ring-red-300' : '']"></textarea>
								<p v-if="isDup(index, 'otherSpecs')" class="text-xs text-red-600 mt-1">
									{{ dupMessage('otherSpecs') }}
								</p>
							</div>

							<div>
								<label class="form-label mb-1 block">
									Images
									<span v-if="!variant.isNew && !isLocked(variant)" class="text-xs font-normal text-gray-400 ml-1">
										(click a tile to replace)
									</span>
								</label>
								<div class="grid grid-cols-3 gap-2">
									<div v-for="(image, imgIndex) in variant.images" :key="imgIndex"
										:class="['upload-tile !h-24', (image.file || image.removed) ? 'ring-2 ring-blue-500' : '']">
										<img v-if="image.url" :src="image.url" class="upload-img" />
										<span v-else class="text-gray-400 text-xs text-center px-1">
											{{ image.removed ? 'Will be removed' : `Image ${imgIndex + 1}` }}
										</span>

										<input v-if="!isLocked(variant)" type="file" accept="image/*"
											class="absolute inset-0 opacity-0 cursor-pointer"
											@change="handleFileUpload($event, variant, imgIndex)" />

										<button v-if="image.url && !isLocked(variant)"
											@click.stop="removeImage(variant, imgIndex)" class="upload-remove">✕</button>
									</div>
								</div>
							</div>
						</div>
					</div>
				</div>
			</div>

			<!-- SAVE BAR -->
			<div v-if="hasChanges" class="sticky bottom-0 bg-white border-t mt-8 pt-4 flex justify-end gap-2">
				<button v-if="!showSaveAndApprove" @click="saveChanges" :disabled="!canSave || isProcessing"
					class="btn-success disabled:opacity-50 disabled:cursor-not-allowed">
					{{ isSaving ? 'Saving...' : (isAdmin ? 'Save Changes' : 'Submit for Approval') }}
				</button>
				<button v-else @click="saveAndApprove" :disabled="!isValid || isProcessing || isSaving"
					class="btn-primary disabled:opacity-50 disabled:cursor-not-allowed">
					{{ isProcessing ? 'Please wait...' : 'Save & Approve' }}
				</button>
			</div>
		</pageCard>

		<Teleport to="body">
			<div v-if="declining" class="fixed inset-0 z-[9999] flex items-center justify-center bg-black/40 p-4"
				@keydown.esc="!isProcessing && (declining = null)">
				<div class="w-full max-w-md bg-white rounded-xl shadow-2xl p-5" role="dialog" aria-modal="true">
					<h3 class="text-lg font-semibold text-gray-800 mb-3">{{ declining.title }}</h3>

					<div class="text-sm text-red-800 bg-red-50 border border-red-200 rounded-lg px-3 py-2 mb-4">
						Declined records are <strong>permanently deleted after 1 week</strong> and cannot be restored.
						The requester can submit a new request.
					</div>

					<label class="form-label">Reason for Decline <span class="text-red-500">*</span></label>
					<textarea v-model="declineReason" rows="4" maxlength="500" autofocus class="form-input"
						placeholder="Enter the reason..."></textarea>
					<p class="text-xs text-gray-400 text-right">{{ declineReason.length }}/500</p>

					<div class="flex justify-end gap-2 mt-4">
						<button @click="declining = null" :disabled="isProcessing"
							class="px-4 py-2 text-sm border rounded-lg hover:bg-gray-100 disabled:opacity-50">
							Cancel
						</button>
						<button @click="submitDecline" :disabled="!declineReason.trim() || isProcessing"
							class="px-4 py-2 text-sm font-medium text-white bg-red-600 rounded-lg hover:bg-red-700 disabled:opacity-50 disabled:cursor-not-allowed">
							{{ isProcessing ? 'Please wait...' : 'Decline' }}
						</button>
					</div>
				</div>
			</div>
		</Teleport>
	</navigation>
</template>