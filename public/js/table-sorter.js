(function () {
  const MONTH_MAP = {
    jan: 0, feb: 1, mar: 2, apr: 3, may: 4, jun: 5,
    jul: 6, aug: 7, sep: 8, oct: 9, nov: 10, dec: 11,
  };

  const NUMERIC_VALUE_PATTERN = /^(?:[⚠✓✗✔✖★☆●▲▼\s]*)?(?:[₹$€£]\s*)?([-+]?[\d,]+(?:\.\d+)?)$/;

  function parseValue(value) {
    if (!value) return { type: 'string', value: '' };

    const trimmed = value.trim();
    const numericMatch = trimmed.match(NUMERIC_VALUE_PATTERN);
    if (numericMatch) {
      const number = parseFloat(numericMatch[1].replace(/,/g, ''));
      if (!Number.isNaN(number)) {
        return { type: 'number', value: number };
      }
    }

    const dateMatch = trimmed.match(/^(\d{1,2})\s+([A-Za-z]+)\s+(\d{4})$/);
    if (dateMatch) {
      const [, day, month, year] = dateMatch;
      const monthIndex = MONTH_MAP[month.substring(0, 3).toLowerCase()] ?? 0;
      return { type: 'number', value: new Date(Number(year), monthIndex, Number(day)).getTime() };
    }

    return { type: 'string', value: trimmed.toLowerCase() };
  }

  function compareParsedValues(a, b, order) {
    const dir = order === 'asc' ? 1 : -1;
    if (a.type === 'number' && b.type === 'number') {
      if (a.value < b.value) return -1 * dir;
      if (a.value > b.value) return 1 * dir;
      return 0;
    }
    if (a.type !== b.type) {
      return (a.type === 'number' ? -1 : 1) * dir;
    }
    return a.value.localeCompare(b.value, undefined, { numeric: true, sensitivity: 'base' }) * dir;
  }

  function getCellValue(row, columnIndex) {
    const cell = row.children[columnIndex];
    return cell ? cell.textContent.trim() : '';
  }

  function sortTable(table, columnIndex, order) {
    const tbody = table.tBodies[0];
    if (!tbody) return;

    const rows = Array.from(tbody.querySelectorAll('tr'))
      .filter((row) => row.children.length > 1 && !row.querySelector('td[colspan]'));
    if (!rows.length) return;

    rows.sort((a, b) => {
      const aValue = parseValue(getCellValue(a, columnIndex));
      const bValue = parseValue(getCellValue(b, columnIndex));
      return compareParsedValues(aValue, bValue, order);
    });

    rows.forEach((row) => tbody.appendChild(row));
  }

  function applySortHeaderState(table, columnIndex, order) {
    const headerRow = table.querySelector('thead');
    if (!headerRow) return;
    const headerCells = Array.from(headerRow.querySelectorAll('th'));
    const targetHeader = headerCells[columnIndex];
    if (!targetHeader || targetHeader.dataset.sortable === 'false' || targetHeader.classList.contains('no-sort')) {
      return;
    }

    headerCells.forEach((cell) => {
      cell.classList.remove('sorted-asc', 'sorted-desc');
    });

    targetHeader.classList.add(order === 'asc' ? 'sorted-asc' : 'sorted-desc');
    targetHeader.dataset.sortOrder = order;
    table.dataset.activeSortCol = String(columnIndex);
    table.dataset.activeSortOrder = order;
  }

  function reapplyTableSort(table) {
    if (!table || table.dataset.activeSortCol === undefined || table.dataset.activeSortCol === '') {
      return false;
    }
    const columnIndex = parseInt(table.dataset.activeSortCol, 10);
    const order = table.dataset.activeSortOrder === 'asc' ? 'asc' : 'desc';
    if (Number.isNaN(columnIndex)) return false;

    sortTable(table, columnIndex, order);
    applySortHeaderState(table, columnIndex, order);
    return true;
  }

  function clearTableSort(table) {
    if (!table) return;
    delete table.dataset.activeSortCol;
    delete table.dataset.activeSortOrder;
    const headerCells = Array.from(table.querySelectorAll('thead th'));
    headerCells.forEach((cell) => {
      cell.classList.remove('sorted-asc', 'sorted-desc');
      if (cell.dataset.sortable !== 'false' && !cell.classList.contains('no-sort')) {
        cell.dataset.sortOrder = 'asc';
      }
    });
  }

  function attachSortableHeaders(table) {
    if (table.dataset.sortAttached === 'true') return;
    const headers = Array.from(table.querySelectorAll('thead th'));
    if (!headers.length) return;

    headers.forEach((th) => {
      if (th.dataset.sortable === 'false' || th.classList.contains('no-sort')) return;
      th.dataset.sortOrder = 'asc';
      th.classList.add('sortable');
      th.addEventListener('click', () => {
        const order = th.dataset.sortOrder === 'asc' ? 'desc' : 'asc';
        const headerRow = th.closest('thead');
        const headerCells = Array.from(headerRow.querySelectorAll('th'));
        const columnIndex = headerCells.indexOf(th);

        applySortHeaderState(table, columnIndex, order);
        sortTable(table, columnIndex, order);

        if (window.TableFilterManager && typeof window.TableFilterManager.refresh === 'function') {
          window.TableFilterManager.refresh(table, true);
        }
      });
    });

    table.dataset.sortAttached = 'true';
  }

  function isEligibleTable(table) {
    return !(
      table.dataset.sortable === 'false' ||
      table.dataset.filterable === 'false' ||
      table.classList.contains('no-sort') ||
      table.classList.contains('no-filter') ||
      table.closest('#printable-report') ||
      table.closest('#printable-sheet')
    );
  }

  function scanTables(root = document) {
    const tables = Array.from(root.querySelectorAll('table:not([data-tabulator="true"])'));
    tables.forEach((table) => {
      if (!isEligibleTable(table)) return;
      attachSortableHeaders(table);
    });
  }

  function resolveTables(target) {
    if (!target || target === document) {
      return Array.from(document.querySelectorAll('table[data-sort-attached="true"]'));
    }
    if (target instanceof HTMLTableElement) {
      return [target];
    }
    if (target.querySelectorAll) {
      return Array.from(target.querySelectorAll('table[data-sort-attached="true"]'));
    }
    return [];
  }

  window.TableSorterManager = {
    scan: scanTables,
    reapply: function (target = document) {
      resolveTables(target).forEach((table) => reapplyTableSort(table));
    },
    clear: function (target = document) {
      resolveTables(target).forEach((table) => clearTableSort(table));
    },
  };

  function observeMutation() {
    const observer = new MutationObserver((mutations) => {
      mutations.forEach((mutation) => {
        mutation.addedNodes.forEach((node) => {
          if (node.nodeType !== Node.ELEMENT_NODE) return;
          if (node.matches('table')) {
            scanTables(node.parentNode || node);
          } else if (node.querySelectorAll) {
            scanTables(node);
          }
        });
      });
    });

    observer.observe(document.documentElement || document.body, {
      childList: true,
      subtree: true,
    });
  }

  function init() {
    scanTables();
    observeMutation();
  }

  document.addEventListener('DOMContentLoaded', init);
})();
