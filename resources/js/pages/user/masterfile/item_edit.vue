<script setup>
import { ref, onMounted, computed, nextTick } from "vue";
import { useRoute, useRouter } from "vue-router";
import axios from "axios";
import { XMarkIcon, PlusIcon, ChevronDownIcon } from "@heroicons/vue/24/solid";
import navigation from "@/components/layouts/navigation.vue";
import pageCard from "@/components/card.vue";

/* ------------------- STATE ------------------- */
const route = useRoute();
const router = useRouter();
const itemId = ref(route.params.id || null);

const goBack = () => {
	router.push("/masterfile/items");
};

/* ------------------- ACCESS CHECK (any logged-in user) ------------------- */
const isAuthorized = ref(false);
const isAdmin = ref(false);

const verifyAccess = async () => {
	const token = localStorage.getItem('token');

	// no session: go to login
	if (!token) {
		router.replace('/');
		return false;
	}

	try {
		// always ask the server, so the role can't be faked from localStorage
		const res = await axios.get('/api/dashboard', {
			headers: {
				Authorization: `Bearer ${token}`,
				Accept: 'application/json'
			}
		});

		const role = String(res.data.role || '').toLowerCase();
		localStorage.setItem('role', res.data.role || '');

		// admin: full edit + approve. everyone else: can only add new variants (pending approval)
		isAdmin.value = role === 'admin';
		isAuthorized.value = true;
		return true;

	} catch (error) {
		// 401 / 403 / anything else: treat as no valid session
		localStorage.removeItem('token');
		localStorage.removeItem('first_name');
		localStorage.removeItem('role');
		router.replace('/');
		return false;
	}
};

const itemCode = ref("");
const itemDescription = ref("");
const sub_cat_name = ref("");
const categoryName = ref("");
const itemApproved = ref(1);

const variants = ref([]);
const isSaving = ref(false);
const isApproving = ref(false);
let variantUid = 0;

/* ------------------- VARIANT FIELD DEFINITIONS ------------------- */
// Order here = order shown in the form
const fieldDefs = [
	{ key: "partNo", label: "Part No" },
	{ key: "type", label: "Type" },
	{ key: "model", label: "Model" },
	{ key: "uom", label: "UOM" },
	{ key: "size", label: "Size" },
	{ key: "color", label: "Color" },
	{ key: "material", label: "Material" },
	{ key: "rating", label: "Rating" }
];

// All text fields sent to the server (includes Other Specs)
const textKeys = ["partNo", "type", "model", "uom", "size", "color", "material", "rating", "otherSpecs"];

// Must match UNIQUE_VARIANT_FIELDS in ItemController
const uniqueFields = ["partNo", "type", "model", "size", "color", "material", "rating"];

const imgUrl = (name) => (name ? `/storage/items/${name}` : "");
const norm = (val) => (val || "").toString().trim().toLowerCase();
const clean = (val) => (val || "").toString().trim();

/* ------------------- LOAD ITEM ------------------- */
onMounted(async () => {
	// any logged-in user can open this page; no session -> login
	if (!(await verifyAccess())) return;

	if (itemId.value) await loadItem(itemId.value);
});

const loadItem = async (id) => {
	const res = await axios.get(`/api/items/${id}`);
	const item = res.data;

	itemCode.value = item.item_code;
	itemDescription.value = item.item_description;
	sub_cat_name.value = item.sub_cat_name;
	categoryName.value = item.category_name;
	itemApproved.value = Number(item.is_approved) || 0;

	variants.value = item.item_variants.map(v => {
		const row = {
			uid: ++variantUid,
			id: v.id,
			expanded: false,
			variant_item_code: v.variant_item_code,
			partNo: v.part_no || "",
			type: v.type || "",
			model: v.model || "",
			size: v.size || "",
			color: v.color || "",
			material: v.material || "",
			uom: v.uom || "",
			rating: v.rating || "",
			otherSpecs: v.other_specs || "",
			images: [v.img1, v.img2, v.img3].map(name => ({
				url: imgUrl(name),
				hadImage: !!name,   // is there a stored file on the server?
				removed: false      // user cleared a stored file
			})),
			isApproved: Number(v.is_approved) === 1,
			isNew: false
		};

		// snapshot of the saved text values, used to detect edits
		row.original = Object.fromEntries(textKeys.map(k => [k, row[k]]));
		return row;
	});
};

/* ------------------- APPROVAL ------------------- */
const pendingVariantCount = computed(() =>
	variants.value.filter(v => !v.isNew && !v.isApproved).length
);

// something in the saved data is still waiting for an admin
const needsApproval = computed(() =>
	!itemApproved.value || pendingVariantCount.value > 0
);

// non-admins can add variants only after the item itself is approved
const canAddVariant = computed(() => isAdmin.value || !!itemApproved.value);

// Existing variants are read-only for non-admins (they can only add new ones)
const isLocked = (variant) => !variant.isNew && !isAdmin.value;

// approve the item (if pending) + every pending variant of it
const approveItem = async () => {
	if (!isAdmin.value || hasChanges.value || isApproving.value) return;

	const what = !itemApproved.value
		? "this item and all its variants"
		: `${pendingVariantCount.value} pending variant(s)`;
	if (!confirm(`Approve ${what}?`)) return;

	try {
		isApproving.value = true;
		await axios.post(`/api/items/${itemId.value}/approve`);
		await loadItem(itemId.value);
	} catch (error) {
		console.error(error);
		alert(error.response?.data?.message || "Failed to approve");
	} finally {
		isApproving.value = false;
	}
};

// approve ONE saved variant (admin only, item must already be approved)
const approveVariant = async (variant) => {
	if (!isAdmin.value || hasChanges.value || isApproving.value) return;
	if (!confirm(`Approve variant ${variant.variant_item_code}?`)) return;

	try {
		isApproving.value = true;
		await axios.post(`/api/items/${itemId.value}/variants/${variant.id}/approve`);
		await loadItem(itemId.value);
	} catch (error) {
		console.error(error);
		alert(error.response?.data?.message || "Failed to approve variant");
	} finally {
		isApproving.value = false;
	}
};

/* ------------------- VARIANT FUNCTIONS ------------------- */
const lastSeries = () => {
	let maxIndex = 0;
	variants.value.forEach(v => {
		if (v.isNew) return;
		const parts = v.variant_item_code.split("-");
		const num = parseInt(parts[parts.length - 1], 10);
		if (!isNaN(num) && num > maxIndex) maxIndex = num;
	});
	return maxIndex;
};

const resequenceNew = () => {
	let seq = lastSeries() + 1;
	variants.value.forEach(v => {
		if (v.isNew) {
			v.variant_item_code = `${itemCode.value}-${String(seq).padStart(3, "0")}`;
			seq++;
		}
	});
};

const addVariant = () => {
	if (!canAddVariant.value) return;

	// accordion style: collapse the others, open the new one
	variants.value.forEach(v => (v.expanded = false));

	const uid = ++variantUid;
	variants.value.push({
		uid,
		id: null,
		expanded: true,
		variant_item_code: "",
		partNo: "",
		type: "",
		model: "",
		size: "",
		color: "",
		material: "",
		uom: "",
		rating: "",
		otherSpecs: "",
		images: [
			{ url: "", hadImage: false, removed: false },
			{ url: "", hadImage: false, removed: false },
			{ url: "", hadImage: false, removed: false }
		],
		isApproved: false,
		isNew: true
	});

	resequenceNew();

	nextTick(() => {
		document.getElementById(`variant-${uid}`)
			?.scrollIntoView({ behavior: "smooth", block: "nearest" });
	});
};

const deleteVariant = (index) => {
	if (!variants.value[index].isNew) return;

	variants.value.splice(index, 1);
	resequenceNew();
};

const toggleVariant = (variant) => {
	variant.expanded = !variant.expanded;
};

const allExpanded = computed(() =>
	variants.value.length > 0 && variants.value.every(v => v.expanded)
);

const toggleAll = () => {
	const open = !allExpanded.value;
	variants.value.forEach(v => (v.expanded = open));
};

/* ------------------- CHANGE TRACKING ------------------- */
// Has this saved variant's field been edited?
const fieldChanged = (v, key) =>
	!v.isNew && clean(v[key]) !== clean(v.original?.[key]);

const isTextChanged = (v) =>
	!v.isNew && textKeys.some(k => fieldChanged(v, k));

const isImagesChanged = (v) =>
	!v.isNew && v.images.some(i => i.file || i.removed);

const isEdited = (v) => isTextChanged(v) || isImagesChanged(v);

const hasNewVariants = computed(() => variants.value.some(v => v.isNew));
// non-admins can't edit saved variants, so they never count as edited
const editedVariants = computed(() =>
	isAdmin.value ? variants.value.filter(isEdited) : []
);
const hasChanges = computed(() => hasNewVariants.value || editedVariants.value.length > 0);

// Empty = no text value in any field (images don't count as a description)
const isVariantEmpty = (v) =>
	!textKeys.some(k => clean(v[k]) !== "");

// Only new or text-edited variants must pass the "not empty" rule
const needsCheck = (v) => v.isNew || isTextChanged(v);

/* ------------------- PER-FIELD DUPLICATE CHECK ------------------- */
// Compares every variant (saved + new). A field is flagged only when it belongs to a
// new variant or was edited, so old data that already repeats a value stays untouched.
const duplicateFieldMap = computed(() => {
	const result = variants.value.map(() => new Set());

	uniqueFields.forEach((field) => {
		const groups = {};

		variants.value.forEach((v, i) => {
			const val = norm(v[field]);
			if (!val) return;
			if (!groups[val]) groups[val] = [];
			groups[val].push(i);
		});

		Object.values(groups).forEach((idxs) => {
			if (idxs.length < 2) return;
			idxs.forEach((i) => {
				const v = variants.value[i];
				if (v.isNew || fieldChanged(v, field)) result[i].add(field);
			});
		});
	});

	return result;
});

const isDup = (index, field) => !!duplicateFieldMap.value[index]?.has(field);
const variantHasDuplicate = (index) => (duplicateFieldMap.value[index]?.size || 0) > 0;

const hasEmptyVariant = computed(() =>
	variants.value.some(v => needsCheck(v) && isVariantEmpty(v))
);

const hasDuplicateVariant = computed(() =>
	duplicateFieldMap.value.some(s => s.size > 0)
);

const canSave = computed(() =>
	hasChanges.value &&
	!hasEmptyVariant.value &&
	!hasDuplicateVariant.value &&
	!isSaving.value
);

/* ------------------- IMAGE FUNCTIONS ------------------- */
const handleFileUpload = (e, variant, imgIndex) => {
	if (isLocked(variant)) return;

	const file = e.target.files[0];
	if (!file) return;

	const img = variant.images[imgIndex];
	img.file = file;
	img.url = URL.createObjectURL(file);
	img.removed = false;

	// allow picking the same file again later
	e.target.value = "";
};

const removeImage = (variant, imgIndex) => {
	if (isLocked(variant)) return;

	const img = variant.images[imgIndex];

	img.url = "";
	delete img.file;
	// if a stored file existed, tell the server to delete it
	img.removed = !variant.isNew && img.hadImage;
};

/* ------------------- SAVE ------------------- */
const saveEditedVariants = async () => {
	const edited = editedVariants.value;
	if (!edited.length) return;

	const formData = new FormData();

	edited.forEach((v, i) => {
		formData.append(`variants[${i}][id]`, v.id);

		textKeys.forEach(k => {
			formData.append(`variants[${i}][${k}]`, clean(v[k]));
		});

		v.images.forEach((img, idx) => {
			if (img.file) {
				formData.append(`variants[${i}][images][${idx}]`, img.file);
			} else if (img.removed) {
				formData.append(`variants[${i}][remove][${idx}]`, "1");
			}
		});
	});

	await axios.post(
		`/api/items/${itemId.value}/update-variants`,
		formData,
		{ headers: { "Content-Type": "multipart/form-data" } }
	);
};

const saveNewVariants = async () => {
	const newVariants = variants.value.filter(v => v.isNew);
	if (!newVariants.length) return;

	const formData = new FormData();

	newVariants.forEach((v, i) => {
		formData.append(`variants[${i}][variant_item_code]`, v.variant_item_code);
		textKeys.forEach(k => {
			formData.append(`variants[${i}][${k}]`, clean(v[k]));
		});

		v.images.forEach((img, idx) => {
			if (img.file) {
				formData.append(`variants[${i}][images][${idx}]`, img.file);
			}
		});
	});

	const res = await axios.post(
		`/api/items/${itemId.value}/variants`,
		formData,
		{ headers: { "Content-Type": "multipart/form-data" } }
	);

	return res.data;
};

const saveChanges = async () => {
	if (!canSave.value) return;

	try {
		isSaving.value = true;

		// 1) existing variants first (admin only), 2) then the new ones
		await saveEditedVariants();
		const result = await saveNewVariants();

		// non-admin: let them know the new variants are waiting for approval
		if (!isAdmin.value && result?.message) alert(result.message);

		// Refresh so new variants get their real ids and stored image paths
		await loadItem(itemId.value);
	} catch (error) {
		console.error(error);
		alert(error.response?.data?.message || "Failed to save changes");
		// reload so the page matches whatever did get saved
		await loadItem(itemId.value);
	} finally {
		isSaving.value = false;
	}
};
</script>

<template>
	<navigation>
		<pageCard v-if="isAuthorized">

			<!-- HEADER -->
			<div class="flex items-center justify-between mb-6">
				<div>
					<h2 class="text-2xl font-bold text-gray-800">
						{{ isAdmin ? 'View Item / Edit Variants' : 'View Item / Add Variants' }}
					</h2>
					<p class="text-sm text-gray-500">
						{{ isAdmin
							? 'Edit variants, update photos and add new variants'
							: 'You can add new variants. They will be reviewed by an admin.' }}
					</p>
				</div>

				<div class="flex items-center gap-2">
					<!-- approve all pending: admin only, and only when something is pending -->
					<button v-if="isAdmin && needsApproval" @click="approveItem"
						:disabled="hasChanges || isApproving"
						:title="hasChanges ? 'Save your changes first' : ''"
						class="px-4 py-2 text-sm font-medium text-white bg-green-600 rounded-lg hover:bg-green-700 transition disabled:opacity-50 disabled:cursor-not-allowed">
						{{ isApproving ? 'Approving...' : 'Approve' }}
					</button>

					<button @click="goBack"
						class="flex items-center px-4 py-2 text-sm border rounded-lg hover:bg-gray-100 transition">
						← Back to List
					</button>
				</div>
			</div>

			<!-- approval status banner -->
			<div v-if="needsApproval"
				class="mb-6 text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-4 py-3">
				<template v-if="!itemApproved">
					This item is <strong>pending approval</strong>.
				</template>
				<template v-else>
					<strong>{{ pendingVariantCount }}</strong>
					variant{{ pendingVariantCount === 1 ? '' : 's' }} pending approval.
				</template>
				<template v-if="isAdmin"> Review or edit below, then click <strong>Approve</strong>.</template>
			</div>

			<!-- ================= ITEM INFO ================= -->
			<div class="bg-gray-50 border rounded-xl p-5 mb-6">
				<h3 class="font-semibold text-gray-700 mb-4">Item Information</h3>

				<div class="grid md:grid-cols-3 gap-4">
					<div>
						<label class="form-label">Item Code</label>
						<input class="form-input bg-gray-100 font-semibold" :value="itemCode" readonly />
					</div>

					<div>
						<label class="form-label">Sub Category</label>
						<input class="form-input bg-gray-100" :value="sub_cat_name" readonly />
					</div>

					<div>
						<label class="form-label">Category</label>
						<input class="form-input bg-gray-100" :value="categoryName" readonly />
					</div>
				</div>

				<div class="mt-4">
					<label class="form-label">Item Description</label>
					<input class="form-input bg-gray-100" :value="itemDescription" readonly />
				</div>
			</div>

			<!-- ================= VARIANTS ================= -->
			<div class="flex justify-between items-center mb-3">
				<h3 class="text-lg font-semibold text-gray-800">
					Variants
					<span class="text-xs font-normal text-gray-500 ml-1">
						({{ variants.length }} total)
					</span>
				</h3>

				<div class="flex items-center gap-2">
					<button v-if="variants.length > 1" @click="toggleAll"
						class="px-3 py-2 text-sm border rounded-lg hover:bg-gray-100 transition">
						{{ allExpanded ? 'Collapse all' : 'Expand all' }}
					</button>

					<button @click="addVariant" :disabled="!canAddVariant"
						class="btn-primary disabled:opacity-50 disabled:cursor-not-allowed">
						<PlusIcon class="w-4 h-4 mr-1" />
						Add Variant
					</button>
				</div>
			</div>

			<p v-if="!canAddVariant" class="text-xs text-gray-400 mb-3">
				You can add variants once an admin approves this item.
			</p>

			<div v-if="variants.length === 0 && canAddVariant"
				class="text-sm text-gray-500 border border-dashed rounded-xl p-6 text-center">
				No variants yet. Click <strong>Add Variant</strong> to add one.
			</div>

			<!-- Variant Cards -->
			<div class="space-y-3">
				<div v-for="(variant, index) in variants" :key="variant.uid" :id="`variant-${variant.uid}`"
					:class="['bg-white border border-l-4 border-l-blue-600 rounded-xl shadow-sm overflow-hidden',
						variantHasDuplicate(index) ? 'ring-2 ring-red-300' : '']">

					<!-- Header (click to expand/collapse) -->
					<div @click="toggleVariant(variant)"
						class="flex items-center gap-3 px-4 py-3 cursor-pointer select-none transition bg-blue-50 hover:bg-blue-100">

						<ChevronDownIcon
							:class="['w-4 h-4 shrink-0 text-blue-700 transition-transform', variant.expanded ? 'rotate-180' : '']" />

						<span
							class="w-7 h-7 rounded-full bg-blue-600 text-white text-xs font-bold flex items-center justify-center shrink-0">
							{{ index + 1 }}
						</span>

						<span
							class="text-xs border border-blue-200 bg-white text-blue-700 rounded px-2 py-0.5 font-medium shrink-0">
							{{ variant.variant_item_code }}
						</span>

						<div class="ml-auto flex items-center gap-2 shrink-0">
							<!-- saved variant waiting for approval -->
							<span v-if="!variant.isNew && !variant.isApproved"
								class="text-xs bg-amber-100 text-amber-700 rounded px-2 py-0.5">Pending</span>

							<!-- approve this variant alone (admin only, item must already be approved) -->
							<button v-if="isAdmin && !variant.isNew && !variant.isApproved && itemApproved"
								@click.stop="approveVariant(variant)"
								:disabled="hasChanges || isApproving"
								:title="hasChanges ? 'Save your changes first' : 'Approve this variant'"
								class="text-xs font-medium text-white bg-green-600 rounded px-2 py-0.5 hover:bg-green-700 disabled:opacity-50 disabled:cursor-not-allowed">
								Approve
							</button>

							<span v-if="variant.isNew"
								class="text-xs bg-green-100 text-green-700 rounded px-2 py-0.5">New</span>
							<span v-if="isEdited(variant) && isAdmin"
								class="text-xs bg-blue-600 text-white rounded px-2 py-0.5">Edited</span>
							<span v-if="variantHasDuplicate(index)"
								class="text-xs bg-red-100 text-red-700 rounded px-2 py-0.5">Duplicate</span>

							<button v-if="variant.isNew" @click.stop="deleteVariant(index)"
								class="text-red-600 hover:bg-red-100 p-1.5 rounded">
								<XMarkIcon class="w-5 h-5" />
							</button>
						</div>
					</div>

					<!-- Body -->
					<div v-if="variant.expanded" class="p-4 space-y-4">
						<p v-if="needsCheck(variant) && isVariantEmpty(variant)" class="text-xs text-amber-600">
							Fill in at least one field to save this variant.
						</p>

						<p v-if="isLocked(variant)" class="text-xs text-gray-400">
							Only an admin can edit existing variants.
						</p>

						<div class="grid grid-cols-2 md:grid-cols-4 gap-3">
							<div v-for="f in fieldDefs" :key="f.key">
								<label :class="['form-label', isDup(index, f.key) ? '!text-red-600' : '']">
									{{ f.label }}
								</label>
								<input v-model="variant[f.key]" :disabled="isLocked(variant)"
									:class="['form-input',
										isLocked(variant) ? 'bg-gray-100 cursor-not-allowed' : '',
										fieldChanged(variant, f.key) ? 'ring-1 ring-blue-300 !border-blue-400' : '',
										isDup(index, f.key) ? '!border-red-500 !bg-red-50 ring-1 ring-red-300' : '']" />
								<p v-if="isDup(index, f.key)" class="text-xs text-red-600 mt-1">
									Already used in another variant of this item.
								</p>
							</div>
						</div>

						<!-- Other specs + images side by side -->
						<div class="grid md:grid-cols-2 gap-4">
							<div>
								<label class="form-label">Other Specs</label>
								<textarea v-model="variant.otherSpecs" rows="4" :disabled="isLocked(variant)"
									:class="['form-input',
										isLocked(variant) ? 'bg-gray-100 cursor-not-allowed' : '',
										fieldChanged(variant, 'otherSpecs') ? 'ring-1 ring-blue-300 !border-blue-400' : '']"></textarea>
							</div>

							<div>
								<label class="form-label mb-1 block">
									Images
									<span v-if="!variant.isNew && isAdmin" class="text-xs font-normal text-gray-400 ml-1">
										(click a tile to replace)
									</span>
								</label>
								<div class="grid grid-cols-3 gap-2">
									<div v-for="(image, imgIndex) in variant.images" :key="imgIndex"
										:class="['upload-tile !h-24',
											(image.file || image.removed) ? 'ring-2 ring-blue-500' : '']">
										<img v-if="image.url" :src="image.url" class="upload-img" />
										<span v-else class="text-gray-400 text-xs text-center px-1">
											{{ image.removed ? 'Will be removed' : `Image ${imgIndex + 1}` }}
										</span>

										<input v-if="!isLocked(variant)" type="file" accept="image/*"
											class="absolute inset-0 opacity-0 cursor-pointer"
											@change="handleFileUpload($event, variant, imgIndex)" />

										<button v-if="image.url && !isLocked(variant)"
											@click.stop="removeImage(variant, imgIndex)"
											class="upload-remove">✕</button>
									</div>
								</div>
							</div>
						</div>
					</div>
				</div>
			</div>

			<!-- SAVE BAR -->
			<div v-if="hasChanges" class="sticky bottom-0 bg-white border-t mt-8 pt-4 flex justify-end">
				<button @click="saveChanges" :disabled="!canSave"
					class="btn-success disabled:opacity-50 disabled:cursor-not-allowed">
					{{ isSaving ? 'Saving...' : (isAdmin ? 'Save Changes' : 'Submit for Approval') }}
				</button>
			</div>

		</pageCard>

		<!-- shown while the access check runs -->
		<div v-else class="py-20 text-center text-gray-400">
			Checking access...
		</div>
	</navigation>
</template>