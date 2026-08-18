(function () {
	"use strict";

	function optionName(kind) {
		return "ppa_settings[" + kind + "][]";
	}

	function addRow(container, kind, placeholder, value) {
		if (!container) {
			return;
		}
		var row = document.createElement("div");
		row.className = "ppa-row";
		row.innerHTML =
			'<input type="text" name="' +
			optionName(kind) +
			'" value="' +
			(value || "") +
			'" placeholder="' +
			placeholder +
			'">' +
			'<button type="button" class="ppa-icon-btn ppa-remove" aria-label="Xóa">&times;</button>';
		container.appendChild(row);
		syncParamLogic();
	}

	function filledValues(container) {
		return Array.prototype.map
			.call(container.querySelectorAll("input[type='text']"), function (input) {
				return input.value.trim().toLowerCase();
			})
			.filter(Boolean);
	}

	function syncParamLogic() {
		var params = document.getElementById("ppa-params");
		var logic = document.getElementById("ppa-param-logic");
		if (!params || !logic) {
			return;
		}
		var filled = filledValues(params);
		logic.classList.toggle("is-visible", filled.length >= 2);
	}

	function syncRevisit() {
		var box = document.getElementById("ppa-allow-revisit");
		var days = document.getElementById("ppa-revisit-days");
		if (!box || !days) {
			return;
		}
		days.classList.toggle("is-visible", box.checked);
	}

	function syncCountryBlock() {
		var box = document.getElementById("ppa-country-block");
		var panel = document.getElementById("ppa-country-panel");
		if (!box || !panel) {
			return;
		}
		panel.classList.toggle("is-visible", box.checked);
	}

	function syncPicker(filterId, listId, countId, selectedLabel, visibleLabel) {
		var filter = document.getElementById(filterId);
		var list = document.getElementById(listId);
		var count = document.getElementById(countId);
		if (!list) {
			return;
		}

		var query = filter && filter.value ? filter.value.trim().toLowerCase() : "";
		var items = list.querySelectorAll("[data-search]");
		var selected = 0;
		var visible = 0;

		Array.prototype.forEach.call(items, function (item) {
			var search = item.getAttribute("data-search") || "";
			var match = "" === query || search.indexOf(query) !== -1;
			item.classList.toggle("is-hidden", !match);
			if (match) {
				visible += 1;
			}
			var box = item.querySelector('input[type="checkbox"]');
			if (box && box.checked) {
				selected += 1;
			}
		});

		if (!count) {
			return;
		}
		if (selected && query) {
			count.textContent = selectedLabel.replace("%d", String(selected)) + " · " + visibleLabel.replace("%d", String(visible));
		} else if (selected) {
			count.textContent = selectedLabel.replace("%d", String(selected));
		} else if (query) {
			count.textContent = visibleLabel.replace("%d", String(visible));
		} else {
			count.textContent = "";
		}
	}

	function syncCountries() {
		syncPicker("ppa-country-filter", "ppa-country-list", "ppa-country-count", "Đã chọn %d quốc gia", "Hiện %d");
	}

	function syncCategories() {
		syncPicker("ppa-category-filter", "ppa-category-list", "ppa-category-count", "Đã chọn %d danh mục", "Hiện %d");
	}

	document.addEventListener("click", function (event) {
		var target = event.target;
		if (!(target instanceof HTMLElement)) {
			return;
		}

		if (target.id === "ppa-add-source") {
			addRow(document.getElementById("ppa-sources"), "sources", "facebook.com", "");
		}

		if (target.id === "ppa-add-param") {
			addRow(document.getElementById("ppa-params"), "params", "fbid", "");
		}

		if (target.classList.contains("ppa-remove")) {
			var row = target.closest(".ppa-row");
			var repeater = row && row.parentElement;
			if (!repeater) {
				return;
			}
			if (repeater.querySelectorAll(".ppa-row").length === 1) {
				var input = row.querySelector("input");
				if (input) {
					input.value = "";
				}
			} else {
				row.remove();
			}
			syncParamLogic();
		}

		var preset = target.closest(".ppa-preset");
		if (preset) {
			var domain = preset.getAttribute("data-domain") || "";
			var sources = document.getElementById("ppa-sources");
			if (!domain || !sources) {
				return;
			}
			var existing = filledValues(sources);
			if (existing.indexOf(domain) !== -1) {
				return;
			}
			var empty = Array.prototype.find.call(sources.querySelectorAll("input[type='text']"), function (input) {
				return input.value.trim() === "";
			});
			if (empty) {
				empty.value = domain;
			} else {
				addRow(sources, "sources", "facebook.com", domain);
			}
		}
	});

	document.addEventListener("input", function (event) {
		var target = event.target;
		if (target instanceof HTMLElement && target.closest("#ppa-params")) {
			syncParamLogic();
		}
	});

	var revisit = document.getElementById("ppa-allow-revisit");
	if (revisit) {
		revisit.addEventListener("change", syncRevisit);
	}

	var countryBlock = document.getElementById("ppa-country-block");
	if (countryBlock) {
		countryBlock.addEventListener("change", syncCountryBlock);
	}

	var countryFilter = document.getElementById("ppa-country-filter");
	var countryList = document.getElementById("ppa-country-list");
	if (countryFilter) {
		countryFilter.addEventListener("input", syncCountries);
	}
	if (countryList) {
		countryList.addEventListener("change", syncCountries);
	}

	var categoryFilter = document.getElementById("ppa-category-filter");
	var categoryList = document.getElementById("ppa-category-list");
	if (categoryFilter) {
		categoryFilter.addEventListener("input", syncCategories);
	}
	if (categoryList) {
		categoryList.addEventListener("change", syncCategories);
	}

	syncParamLogic();
	syncRevisit();
	syncCountryBlock();
	syncCountries();
	syncCategories();
})();
