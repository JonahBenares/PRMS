<script setup>
import { ref, computed, watch, onMounted, nextTick } from "vue";
import { useRouter } from "vue-router";
import axios from "axios";
import { XMarkIcon, PlusIcon, ChevronDownIcon } from "@heroicons/vue/24/solid";
import navigation from "@/components/layouts/navigation.vue";
import pageCard from "@/components/card.vue";
import { useRole } from "@/composables/useRole";

const router = useRouter();
const goBack = () => router.push("/masterfile/items");

/* ------------------- ACCESS CHECK (admin and power user) ------------------- */
const { isAdmin, canAdd, status, refreshRole } = useRole();

const checkAccess = () => {
	if (status.value === "unauthenticated") router.replace("/");
	else if (status.value === "ok" && !canAdd("items")) router.replace("/masterfile/items");
};

watch([status, () => canAdd("items")], checkAccess);

/* ------------------- STATE ------------------- */
const subCategories = ref([]);
const selectedSubCategory = ref(null);
const categoryName = ref("");
const itemDescription = ref("");
const isSaving = ref(false);

const itemCode = ref("");
const variants = ref([]);
let variantUid = 0;

/* ---------------- SUB CATEGORY: SEARCHABLE DROPDOWN ---------------- */
const subCategorySearch = ref("");
const showSubCategoryDropdown = ref(false);

const filteredSubCategories = computed(() => {
	const q = subCategorySearch.value.trim().toLowerCase();

	// empty box or the selected value: list everything so the user can switch
	if (!q || q === selectedSubCategory.value?.sub_cat_name.toLowerCase()) {
		return subCategories.value;
	}

	return subCategories.value.filter(sub => sub.sub_cat_name.toLowerCase().includes(q));
});

const openSubCategoryDropdown = () => {
	showSubCategoryDropdown.value = true;
};

const selectSubCategory = (sub) => {
	selectedSubCategory.value = sub;
	categoryName.value = sub.category_name;
	subCategorySearch.value = sub.sub_cat_name;
	showSubCategoryDropdown.value = false;
};

// editing the text away from the selection clears it
watch(subCategorySearch, (val) => {
	if (selectedSubCategory.value && val !== selectedSubCategory.value.sub_cat_name) {
		selectedSubCategory.value = null;
		categoryName.value = "";
	}
});

/* ---------------- LOAD ---------------- */
const fetchNextCodes = async () => {
	try {
		const res = await axios.get("/api/items/last_series");
		itemCode.value = res.data.item_code;
		variants.value = [];
	} catch (error) {
		console.error("Error fetching next codes:", error);
	}
};

onMounted(async () => {
	await refreshRole();
	checkAccess();
	if (!canAdd("items")) return;

	try {
		const res = await axios.get("/api/subcategories");
		subCategories.value = res.data;
		await fetchNextCodes();
	} catch (error) {
		console.error("Error loading subcategories:", error);
	}
});

/* ---------------- ITEM DESCRIPTION: REAL-TIME DUPLICATE CHECK ---------------- */
const hasItemDescription = computed(() => itemDescription.value.trim() !== "");
const descriptionExists = ref(false);
const checkingDescription = ref(false);
let descTimer = null;

watch(itemDescription, (val) => {
	clearTimeout(descTimer);
	descriptionExists.value = false;

	const q = val.trim();
	if (!q) {
		checkingDescription.value = false;
		return;
	}

	checkingDescription.value = true;
	descTimer = setTimeout(async () => {
		try {
			const res = await axios.get("/api/items/check_description", {
				params: { description: q }
			});
			// ignore stale responses
			if (itemDescription.value.trim() === q) descriptionExists.value = !!res.data.exists;
		} catch (error) {
			console.error("Error checking description:", error);
		} finally {
			if (itemDescription.value.trim() === q) checkingDescription.value = false;
		}
	}, 400);
});

/* ---------------- REQUIRED FIELDS CLEARED AFTER ADDING VARIANTS ---------------- */
const hasVariants = computed(() => variants.value.length > 0);
const subCategoryError = computed(() => hasVariants.value && !selectedSubCategory.value);
const descriptionError = computed(() => hasVariants.value && !hasItemDescription.value);

/* ------------------- VARIANT FIELDS ------------------- */
// order here = order in the form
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

const norm = (val) => (val || "").toString().trim().toLowerCase();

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
		: "Already used in another variant.";

/* ------------------- VARIANTS ------------------- */
const canAddVariant = computed(() => hasItemDescription.value && !!selectedSubCategory.value);

const makeVariantCode = (i) => `${itemCode.value}-${String(i + 1).padStart(3, "0")}`;

const addVariant = () => {
	if (!canAddVariant.value) return;

	// accordion style: collapse the others, open the new one
	variants.value.forEach(v => (v.expanded = false));

	const uid = ++variantUid;
	variants.value.push({
		uid,
		expanded: true,
		variant_item_code: makeVariantCode(variants.value.length),
		...Object.fromEntries(textKeys.map(k => [k, ""])),
		images: [{ url: "" }, { url: "" }, { url: "" }]
	});

	nextTick(() => {
		document.getElementById(`variant-${uid}`)
			?.scrollIntoView({ behavior: "smooth", block: "nearest" });
	});
};

const deleteVariant = (index) => {
	variants.value.splice(index, 1);
	variants.value.forEach((v, i) => (v.variant_item_code = makeVariantCode(i)));
};

const allExpanded = computed(() =>
	variants.value.length > 0 && variants.value.every(v => v.expanded)
);

const toggleAll = () => {
	const open = !allExpanded.value;
	variants.value.forEach(v => (v.expanded = open));
};

// images don't count as a description
const isVariantEmpty = (v) => !textKeys.some(k => norm(v[k]) !== "");

/* ------------------- DUPLICATE CHECK ------------------- */
// one Set of duplicated field keys per variant
const duplicateFieldMap = computed(() =>
	variants.value.map((v, i) => new Set(
		textKeys.filter(field =>
			variants.value.some((o, j) => j !== i && clashes(v, o, field))
		)
	))
);

const isDup = (index, field) => !!duplicateFieldMap.value[index]?.has(field);
const variantHasDuplicate = (index) => (duplicateFieldMap.value[index]?.size || 0) > 0;

const hasEmptyVariant = computed(() => variants.value.some(isVariantEmpty));
const hasDuplicateVariant = computed(() => duplicateFieldMap.value.some(s => s.size > 0));

/* ------------------- IMAGES ------------------- */
const handleFileUpload = (e, variant, imgIndex) => {
	const file = e.target.files[0];
	if (!file) return;

	variant.images[imgIndex].file = file;
	variant.images[imgIndex].url = URL.createObjectURL(file);
	e.target.value = "";
};

const removeImage = (variant, imgIndex) => {
	variant.images[imgIndex].url = "";
	delete variant.images[imgIndex].file;
};

/* ------------------- SAVE ------------------- */
const canSave = computed(() =>
	canAdd("items") &&
	hasItemDescription.value &&
	!!selectedSubCategory.value &&
	!descriptionExists.value &&
	!checkingDescription.value &&
	hasVariants.value &&
	!hasEmptyVariant.value &&
	!hasDuplicateVariant.value &&
	!isSaving.value
);

const saveItem = async () => {
	if (!canSave.value) return;

	try {
		isSaving.value = true;

		const formData = new FormData();
		formData.append("item_code", itemCode.value);
		formData.append("sub_category_id", selectedSubCategory.value.id);
		formData.append("item_description", itemDescription.value.trim());

		variants.value.forEach((variant, vIndex) => {
			formData.append(`variants[${vIndex}][variant_item_code]`, variant.variant_item_code);
			textKeys.forEach(k => formData.append(`variants[${vIndex}][${k}]`, variant[k]));

			variant.images.forEach((img, imgIndex) => {
				if (img.file) formData.append(`variants[${vIndex}][images][${imgIndex}]`, img.file);
			});
		});

		const res = await axios.post("/api/items", formData, {
			headers: { "Content-Type": "multipart/form-data" }
		});

		if (res.data.status === "success") {
			// non-admin: tell them it is waiting for approval
			if (!isAdmin.value) alert(res.data.message);
			window.location.href = `/masterfile/items/edit/${res.data.item_id}`;
		}
	} catch (error) {
		console.error(error);
		alert(error.response?.data?.message || "Failed to save item");
	} finally {
		isSaving.value = false;
	}
};
</script>

<template>
	<navigation>
		<pageCard v-if="canAdd('items')">
			<!-- HEADER -->
			<div class="flex items-center justify-between mb-6">
				<div>
					<h2 class="text-2xl font-bold text-gray-800">Add Item</h2>
					<p class="text-sm text-gray-500">Create item and manage its variants</p>
				</div>

				<button @click="goBack"
					class="flex items-center px-4 py-2 text-sm border rounded-lg hover:bg-gray-100 transition">
					← Back to List
				</button>
			</div>

			<div v-if="!isAdmin"
				class="mb-6 text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-4 py-3">
				This item will be saved as <strong>pending</strong> and needs an admin's approval before it is final.
			</div>

			<!-- ITEM INFO -->
			<div class="bg-gray-50 border rounded-xl p-5 mb-6">
				<h3 class="font-semibold text-gray-700 mb-4">Item Information</h3>

				<div class="grid md:grid-cols-3 gap-4">
					<div>
						<label class="form-label">Item Code</label>
						<input type="text" :value="itemCode" readonly class="form-input bg-gray-100 font-semibold" />
					</div>

					<div class="relative">
						<label :class="['form-label', subCategoryError ? '!text-red-600' : '']">
							Sub Category <span class="text-red-500">*</span>
						</label>
						<input v-model="subCategorySearch" @focus="openSubCategoryDropdown"
							@click="openSubCategoryDropdown" @input="openSubCategoryDropdown"
							@blur="showSubCategoryDropdown = false" placeholder="Search sub category..."
							autocomplete="off"
							:class="['form-input', subCategoryError ? '!border-red-500 !bg-red-50 ring-1 ring-red-300' : '']" />
						<p v-if="subCategoryError" class="text-xs text-red-600 mt-1">
							Sub category is required. Select one from the list.
						</p>

						<div v-if="showSubCategoryDropdown"
							class="absolute z-20 mt-1 w-full bg-white border rounded-lg shadow-lg max-h-56 overflow-y-auto">
							<div v-if="filteredSubCategories.length === 0" class="px-3 py-2 text-sm text-gray-400">
								No matches found.
							</div>

							<div v-for="sub in filteredSubCategories" :key="sub.id"
								@mousedown.prevent="selectSubCategory(sub)"
								class="px-3 py-2 text-sm cursor-pointer hover:bg-blue-50 text-gray-800">
								{{ sub.sub_cat_name }}
							</div>
						</div>
					</div>

					<div>
						<label class="form-label">Category</label>
						<input :value="categoryName" readonly class="form-input bg-gray-100" />
					</div>
				</div>

				<div class="mt-4">
					<label :class="['form-label', (descriptionError || descriptionExists) ? '!text-red-600' : '']">
						Item Description <span class="text-red-500">*</span>
					</label>
					<input v-model="itemDescription" placeholder="Enter item description..."
						:class="['form-input', (descriptionError || descriptionExists) ? '!border-red-500 !bg-red-50 ring-1 ring-red-300' : '']" />
					<p v-if="descriptionError" class="text-xs text-red-600 mt-1">Item description is required.</p>
					<p v-else-if="checkingDescription" class="text-xs text-gray-400 mt-1">Checking...</p>
					<p v-else-if="descriptionExists" class="text-xs text-red-600 mt-1">
						This item description already exists.
					</p>
				</div>
			</div>

			<!-- VARIANTS -->
			<div class="flex justify-between items-center mb-3">
				<h3 class="text-lg font-semibold text-gray-800">
					Variants <span class="text-red-500">*</span>
					<span class="text-xs font-normal text-gray-500 ml-1">
						({{ variants.length }} added, at least 1 required)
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

			<p v-if="!canAddVariant && !hasVariants" class="text-xs text-gray-400 mb-3">
				Select a sub category and enter an item description before adding variants.
			</p>

			<div v-if="canAddVariant && !hasVariants"
				class="text-sm text-gray-500 border border-dashed rounded-xl p-6 text-center">
				No variants yet. Click <strong>Add Variant</strong> to add at least one.
			</div>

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

						<div class="ml-auto flex items-center gap-2 shrink-0">
							<span v-if="variantHasDuplicate(index)"
								class="text-xs bg-red-100 text-red-700 rounded px-2 py-0.5">Duplicate</span>
							<button @click.stop="deleteVariant(index)" class="text-red-600 hover:bg-red-100 p-1.5 rounded">
								<XMarkIcon class="w-5 h-5" />
							</button>
						</div>
					</div>

					<div v-if="variant.expanded" class="p-4 space-y-4">
						<p v-if="isVariantEmpty(variant)" class="text-xs text-amber-600">
							Fill in at least one field to save this variant.
						</p>

						<div class="grid grid-cols-2 md:grid-cols-4 gap-3">
							<div v-for="f in fieldDefs" :key="f.key" :class="f.span">
								<label :class="['form-label', isDup(index, f.key) ? '!text-red-600' : '']">
									{{ f.label }}
								</label>
								<input v-model="variant[f.key]"
									:class="['form-input', isDup(index, f.key) ? '!border-red-500 !bg-red-50 ring-1 ring-red-300' : '']" />
								<p v-if="isDup(index, f.key)" class="text-xs text-red-600 mt-1">{{ dupMessage(f.key) }}</p>
							</div>
						</div>

						<div class="grid md:grid-cols-2 gap-4">
							<div>
								<label :class="['form-label', isDup(index, 'otherSpecs') ? '!text-red-600' : '']">
									Other Specs
								</label>
								<textarea v-model="variant.otherSpecs" rows="4"
									:class="['form-input', isDup(index, 'otherSpecs') ? '!border-red-500 !bg-red-50 ring-1 ring-red-300' : '']"></textarea>
								<p v-if="isDup(index, 'otherSpecs')" class="text-xs text-red-600 mt-1">
									{{ dupMessage('otherSpecs') }}
								</p>
							</div>

							<div>
								<label class="form-label mb-1 block">Images</label>
								<div class="grid grid-cols-3 gap-2">
									<div v-for="(image, imgIndex) in variant.images" :key="imgIndex" class="upload-tile !h-24">
										<img v-if="image.url" :src="image.url" class="upload-img" />
										<span v-else class="text-gray-400 text-xs text-center px-1">
											Image {{ imgIndex + 1 }}
										</span>

										<input type="file" accept="image/*" class="absolute inset-0 opacity-0 cursor-pointer"
											@change="handleFileUpload($event, variant, imgIndex)" />

										<button v-if="image.url" @click.stop="removeImage(variant, imgIndex)"
											class="upload-remove">✕</button>
									</div>
								</div>
							</div>
						</div>
					</div>
				</div>
			</div>

			<!-- SAVE BAR -->
			<div class="sticky bottom-0 bg-white border-t mt-8 pt-4 flex justify-end">
				<button @click="saveItem" :disabled="!canSave"
					class="btn-success disabled:opacity-50 disabled:cursor-not-allowed">
					{{ isSaving ? 'Saving...' : (isAdmin ? 'Save Item' : 'Submit for Approval') }}
				</button>
			</div>
		</pageCard>

	</navigation>
</template>