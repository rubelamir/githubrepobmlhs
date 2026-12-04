(function () {
  'use strict';

  var form = document.getElementById('resultStudentSearch');
  var input = document.getElementById('resultStudentSearchInput');
  var body = document.getElementById('resultStudentBody');
  var status = document.getElementById('resultStudentCount');
  if (!form || !input || !body || !status) { return; }

  var timer = null;
  var seq = 0;
  var cols = ['class', 'section', 'roll', 'name', 'father', 'mother'];
  var fit = { 'class': true, section: true, roll: true };

  function toBn(value) {
    return String(value).replace(/[0-9]/g, function (d) { return '০১২৩৪৫৬৭৮৯'.charAt(Number(d)); });
  }

  function cell(text) {
    var td = document.createElement('td');
    td.textContent = text;
    return td;
  }

  function render(rows, query) {
    body.textContent = '';
    rows.forEach(function (row) {
      var tr = document.createElement('tr');
      var pic = document.createElement('td');
      var img = document.createElement('img');
      img.className = 'school-search-photo';
      img.src = row.photo;
      img.alt = row.name;
      img.width = 44;
      img.height = 54;
      img.loading = 'lazy';
      img.onerror = function () { img.classList.add('is-broken'); };
      pic.appendChild(img);
      tr.appendChild(pic);
      cols.forEach(function (key) {
        var td = cell(row[key]);
        if (fit[key]) { td.className = 'school-ssr-col-fit'; }
        tr.appendChild(td);
      });
      var td = document.createElement('td');
      var a = document.createElement('a');
      a.className = 'school-search-view';
      a.href = row.url;
      a.textContent = 'View';
      td.appendChild(a);
      tr.appendChild(td);
      body.appendChild(tr);
    });
    if (!query) {
      status.textContent = 'খুঁজতে নাম, রোল, পিতা/মাতার নাম বা মোবাইল নম্বর লিখুন';
    } else if (!rows.length) {
      status.textContent = 'কোন তথ্য খুঁজে পাওয়া যায় নাই';
    } else {
      status.textContent = '“' + query + '” এর সাথে মিলেছে ' + toBn(rows.length) + ' জন ছাত্র-ছাত্রী';
    }
  }

  function load() {
    var query = input.value.trim();
    var id = ++seq;
    if (window.history && history.replaceState) {
      history.replaceState(null, '', query ? '?q=' + encodeURIComponent(query) : location.pathname);
    }
    if (!query) { render([], ''); return; }
    fetch(form.getAttribute('data-live-url') + '?live=1&q=' + encodeURIComponent(query), { headers: { Accept: 'application/json' } })
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (id === seq) { render(data.rows || [], query); }
      })
      .catch(function () {
        if (id === seq) { status.textContent = 'তথ্য লোড করা যায়নি, আবার চেষ্টা করুন'; }
      });
  }

  input.addEventListener('input', function () {
    clearTimeout(timer);
    timer = setTimeout(load, 250);
  });
  form.addEventListener('submit', function (event) {
    event.preventDefault();
    clearTimeout(timer);
    load();
  });
})();
