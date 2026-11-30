(() => {
  const rows = document.getElementById('student-rows');
  const template = document.getElementById('student-row-template');
  const addButton = document.getElementById('add-student');
  let nextId = rows ? rows.querySelectorAll('[data-student-row]').length : 0;

  if (!rows || !template || !addButton) {
    return;
  }

  const updateRows = () => {
    const studentRows = Array.from(rows.querySelectorAll('[data-student-row]'));
    studentRows.forEach((row, index) => {
      row.querySelector('legend').textContent = `Student ${index + 1}`;
      const removeButton = row.querySelector('[data-remove-student]');
      removeButton.disabled = studentRows.length === 1;
    });
    addButton.disabled = studentRows.length >= 10;
  };

  addButton.addEventListener('click', () => {
    if (rows.querySelectorAll('[data-student-row]').length >= 10) {
      return;
    }

    const row = template.content.firstElementChild.cloneNode(true);
    let index = nextId++;
    while (document.getElementById(`student-name-${index}`)) {
      index = nextId++;
    }
    row.querySelectorAll('[data-student-input]').forEach((input) => {
      const field = input.dataset.studentInput;
      input.id = `student-${field}-${index}`;
      row.querySelector(`[data-student-label="${field}"]`).htmlFor = input.id;
    });
    rows.appendChild(row);
    updateRows();
  });

  rows.addEventListener('click', (event) => {
    const button = event.target.closest('[data-remove-student]');
    if (!button || !rows.contains(button)) {
      return;
    }

    button.closest('[data-student-row]').remove();
    updateRows();
  });

  updateRows();
})();
