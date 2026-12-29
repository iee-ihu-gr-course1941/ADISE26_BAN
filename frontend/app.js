const API_BASE = '../api';

const state = {
  token: null,
  username: null,
  myColor: null, // 'R' ή 'B'
  selectedCard: null,
  selectedPiece: null, // { x, y }
  latestData: null,
};

let botBusy = false;
let lastBotTurnKey = '';
let gameOverShownKey = '';

function setMessage(text, isError = true) {
  const el = document.getElementById('statusMessage');
  if (!el) return;
  el.textContent = text || '';
  el.style.color = isError ? '#b00020' : '#0a7a2f';
}

async function apiRequest(endpoint, method = 'GET', body = null) {
  const options = {
    method,
    headers: { 'Content-Type': 'application/json' },
  };
  if (body) options.body = JSON.stringify(body);

  const res = await fetch(`${API_BASE}/${endpoint}`, options);
  const data = await res.json().catch(() => ({}));
  if (!res.ok) {
    throw new Error(data.error || data.message || `HTTP ${res.status}`);
  }
  return data;
}

function hideGameOverPopup() {
  const modal = document.getElementById('gameOverModal');
  if (modal) modal.classList.add('hidden');
}

function showGameOverPopup(gameStatus) {
  const modal = document.getElementById('gameOverModal');
  const titleEl = document.getElementById('gameOverTitle');
  const textEl = document.getElementById('gameOverText');
  if (!modal || !titleEl || !textEl) return;

  if (!gameStatus || gameStatus.status !== 'ended') {
    hideGameOverPopup();
    gameOverShownKey = '';
    return;
  }

  const winner = gameStatus.result || '—';
  const key = `${gameStatus.status}:${winner}`;
  if (gameOverShownKey === key) return;
  gameOverShownKey = key;

  titleEl.textContent = 'Το παιχνίδι τελείωσε!';
  textEl.textContent = `Νικητής: ${winner === 'R' ? 'Red (R)' : winner === 'B' ? 'Blue (B)' : winner}.`;
  modal.classList.remove('hidden');
}

function updateHeaderInfo() {
  const playerEl = document.getElementById('playerInfo');
  const turnEl = document.getElementById('turnInfo');
  const statusEl = document.getElementById('gameStatusInfo');

  if (playerEl) {
    playerEl.textContent = state.myColor
      ? `Παίκτης: ${state.username} (${state.myColor})`
      : 'Παίκτης: Θεατής / Μη συνδεδεμένος';
  }

  const st = state.latestData?.game_status || {};
  if (turnEl) turnEl.textContent = `Σειρά: ${st.p_turn || '—'}`;
  if (statusEl) statusEl.textContent = `Κατάσταση: ${st.status || '—'}`;
}

function renderCardGrid(moves) {
  const grid = document.createElement('div');
  grid.className = 'card-grid';

  for (let y = 2; y >= -2; y--) {
    for (let x = -2; x <= 2; x++) {
      const cell = document.createElement('div');
      cell.className = 'card-cell';
      if (x === 0 && y === 0) {
        cell.classList.add('center');
      } else if (moves.some((m) => Number(m.dx) === x && Number(m.dy) === y)) {
        cell.classList.add('move');
      }
      grid.appendChild(cell);
    }
  }
  return grid;
}

function renderCards(cards = []) {
  const blueContainer = document.getElementById('blueCards');
  const redContainer = document.getElementById('redCards');
  const neutralContainer = document.getElementById('neutralCard');

  if (blueContainer) blueContainer.innerHTML = '';
  if (redContainer) redContainer.innerHTML = '';
  if (neutralContainer) neutralContainer.innerHTML = '';

  cards.forEach((card) => {
    const el = document.createElement('div');
    el.className = 'card';
    if (state.selectedCard === card.card_name) el.classList.add('selected');

    const title = document.createElement('div');
    title.className = 'card-title';
    title.innerHTML = `<span>${card.card_name}</span><span>${card.holder}</span>`;
    el.appendChild(title);

    el.appendChild(renderCardGrid(card.moves || []));

    if (card.holder === state.myColor) {
      el.addEventListener('click', () => {
        state.selectedCard = card.card_name;
        renderBoard();
      });
    }

    if (card.holder === 'B' && blueContainer) blueContainer.appendChild(el);
    else if (card.holder === 'R' && redContainer) redContainer.appendChild(el);
    else if (card.holder === 'NEUTRAL' && neutralContainer) neutralContainer.appendChild(el);
  });
}

function renderBoard() {
  const data = state.latestData;
  if (!data) return;

  updateHeaderInfo();
  showGameOverPopup(data.game_status);
  renderCards(data.cards || []);

  const boardEl = document.getElementById('board');
  if (!boardEl) return;
  boardEl.innerHTML = '';

  const cellMap = new Map();
  (data.board || []).forEach((c) => cellMap.set(`${c.x},${c.y}`, c));

  for (let y = 5; y >= 1; y--) {
    for (let x = 1; x <= 5; x++) {
      const info = cellMap.get(`${x},${y}`) || { x, y };
      const cell = document.createElement('div');
      cell.className = 'cell';

      if (x === 3 && y === 1) cell.classList.add('temple-red');
      if (x === 3 && y === 5) cell.classList.add('temple-blue');

      if (state.selectedPiece && state.selectedPiece.x === x && state.selectedPiece.y === y) {
        cell.classList.add('selected');
      }

      if (info.piece_color && info.piece_type) {
        const piece = document.createElement('div');
        piece.className = `piece ${info.piece_color}`;
        piece.textContent = info.piece_type;
        cell.appendChild(piece);
      }

      const coord = document.createElement('span');
      coord.className = 'coord';
      coord.textContent = `${x},${y}`;
      cell.appendChild(coord);

      cell.addEventListener('click', () => onCellClick(x, y, info));
      boardEl.appendChild(cell);
    }
  }
}

async function onCellClick(x, y, info) {
  if (!state.token || !state.myColor) {
    setMessage('Συνδέσου πρώτα για να παίξεις.');
    return;
  }

  const st = state.latestData?.game_status || {};
  if (st.status === 'ended') {
    setMessage('Η παρτίδα έχει τελειώσει.');
    return;
  }

  if (st.p_turn !== state.myColor) {
    setMessage('Δεν είναι η σειρά σου.');
    return;
  }

  // Επιλογή δικού μας πιονιού
  if (info.piece_color === state.myColor && !state.selectedPiece) {
    state.selectedPiece = { x, y };
    setMessage('');
    renderBoard();
    return;
  }

  // Αλλαγή επιλεγμένου πιονιού
  if (info.piece_color === state.myColor) {
    state.selectedPiece = { x, y };
    renderBoard();
    return;
  }

  // Εκτέλεση κίνησης
  if (state.selectedPiece && state.selectedCard) {
    try {
      const res = await apiRequest('move.php', 'POST', {
        token: state.token,
        card_name: state.selectedCard,
        x1: state.selectedPiece.x,
        y1: state.selectedPiece.y,
        x2: x,
        y2: y,
      });

      state.selectedPiece = null;
      state.selectedCard = null;

      if (res.winner) {
        setMessage(`Νίκησε ο παίκτης ${res.winner} (${res.win_reason})!`, false);
      } else {
        setMessage('Η κίνηση έγινε επιτυχώς.', false);
      }
      await refreshBoard();
    } catch (err) {
      setMessage(err.message);
    }
  } else if (!state.selectedCard) {
    setMessage('Επίλεξε πρώτα μια από τις κάρτες σου.');
  }
}

async function runSimpleBot() {
  const botCheckbox = document.getElementById('botToggle');
  const botEnabled = botCheckbox ? botCheckbox.checked : true;
  if (!botEnabled || botBusy) return;
  if (!state.token || !state.latestData) return;

  const st = state.latestData.game_status || {};
  if (st.status === 'ended' || st.status === 'aborted' || st.status === 'aborded') return;

  if (st.p_turn !== 'B') {
    lastBotTurnKey = '';
    return;
  }

  const turnKey = `${st.status}:${st.p_turn}:${(state.latestData.board || [])
    .map((c) => `${c.x},${c.y},${c.piece_color \vert{}\vert{} ''},${c.piece_type || ''}`)
    .join('|')}`;
  if (turnKey === lastBotTurnKey) return;

  botBusy = true;
  try {
    const res = await apiRequest('bot_move.php', 'POST', { token: state.token });
    lastBotTurnKey = turnKey;

    if (res.winner) {
      setMessage(`Νίκησε ο παίκτης ${res.winner} (${res.win_reason})!`, false);
    } else if (res.action === 'pass') {
      setMessage('Το Bot έκανε πάσο.', false);
    } else {
      setMessage('Το Bot έπαιξε.', false);
    }
    await refreshBoard();
  } catch (err) {
    if (!String(err.message || '').includes('Not player turn')) {
      setMessage(err.message);
    }
  } finally {
    botBusy = false;
  }
}

async function refreshBoard() {
  try {
    const data = await apiRequest('board.php', 'GET');
    state.latestData = data;
    renderBoard();
    await runSimpleBot();
  } catch (err) {
    setMessage(err.message);
  }
}

async function joinGame() {
  const usernameInput = document.getElementById('usernameInput');
  const colorSelect = document.getElementById('colorSelect');
  const username = usernameInput ? usernameInput.value.trim() : '';
  const piece_color = colorSelect ? colorSelect.value : '';

  if (!username) {
    setMessage('Γράψε ένα όνομα παίκτη.');
    return;
  }

  try {
    const body = { username };
    if (piece_color) body.piece_color = piece_color;

    const res = await apiRequest('join.php', 'POST', body);
    state.token = res.token;
    state.username = res.username || username;
    state.myColor = res.piece_color;
    state.selectedCard = null;
    state.selectedPiece = null;
    lastBotTurnKey = '';

    setMessage(`Συνδέθηκες ως ${state.username} (${state.myColor}).`, false);
    await refreshBoard();
  } catch (err) {
    setMessage(err.message);
  }
}

async function resetGame() {
  try {
    await apiRequest('reset.php', 'POST');
    state.selectedCard = null;
    state.selectedPiece = null;
    lastBotTurnKey = '';
    gameOverShownKey = '';
    hideGameOverPopup();
    setMessage('Η παρτίδα έγινε reset.', false);
    await refreshBoard();
  } catch (err) {
    setMessage(err.message);
  }
}

async function passTurn() {
  if (!state.token) {
    setMessage('Συνδέσου πρώτα.');
    return;
  }
  try {
    await apiRequest('pass.php', 'POST', { token: state.token });
    state.selectedCard = null;
    state.selectedPiece = null;
    setMessage('Έκανες πάσο.', false);
    await refreshBoard();
  } catch (err) {
    setMessage(err.message);
  }
}

document.addEventListener('DOMContentLoaded', () => {
