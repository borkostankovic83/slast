document.addEventListener("DOMContentLoaded", () => {
  const filters = document.querySelectorAll("[data-filter]");
  const cards = document.querySelectorAll(".cake-card[data-category]");
  const noResults = document.querySelector("#noResults");

  filters.forEach((button) => {
    button.addEventListener("click", () => {
      const selected = button.dataset.filter;
      let visibleCount = 0;

      filters.forEach((filter) => {
        const active = filter === button;
        filter.classList.toggle("is-active", active);
        filter.setAttribute("aria-pressed", String(active));
      });

      cards.forEach((card) => {
        const visible = selected === "all" || card.dataset.category === selected;
        card.classList.toggle("d-none", !visible);
        visibleCount += Number(visible);
      });

      noResults?.classList.toggle("d-none", visibleCount > 0);
    });
  });

  document.querySelectorAll("form[data-confirm]").forEach((form) => {
    form.addEventListener("submit", (event) => {
      if (!window.confirm(form.dataset.confirm)) {
        event.preventDefault();
      }
    });
  });

  const recipeRows = document.querySelector("[data-recipe-ingredient-rows]");
  const recipeRowTemplate = document.querySelector("#recipe-ingredient-row-template");
  document.querySelector("[data-add-recipe-ingredient]")?.addEventListener("click", () => {
    if (recipeRows && recipeRowTemplate instanceof HTMLTemplateElement) {
      recipeRows.append(recipeRowTemplate.content.cloneNode(true));
    }
  });

  recipeRows?.addEventListener("click", (event) => {
    if (!(event.target instanceof Element)) {
      return;
    }
    const removeButton = event.target.closest("[data-remove-recipe-ingredient]");
    if (!removeButton) {
      return;
    }
    const row = removeButton.closest(".recipe-line");
    if (row && recipeRows.querySelectorAll(".recipe-line").length > 1) {
      row.remove();
    }
  });
});
