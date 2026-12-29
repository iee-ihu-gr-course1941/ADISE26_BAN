const API_BASE = '../api';

let state = {
  token: sessionStorage.getItem('onitama_token') || '',
  myColor: sessionStorage.getItem('onitama_color') || '',
  username: sessionStorage.getItem('onitama_user') || '',
  selectedCardId: null,
  selectedFrom: null,
  legalMoves: [],
  latestData: null
};

let shownGameOverKey = null;
let botBusy = false;
let lastBotTurnKey = '';

async function apiRequest(endpoint, method = 'GET', body = null) {
  const options = { method, headers: {} };
  let url = `${API_BASE}/${endpoint}`;

  if (method === 'GET' && body) {
    const params = new URLSearchParams(body);
    url += `?${params.toString()}`;
  } else if (body) {
    options.headers['Content-Type'] = 'application/json';
    options.body = JSON.stringify(body);
  }

  const res = await fetch(url, options);
  const data = await res.json();
  if (!res.ok || data.ok === false) {
    throw new Error(data.error || 'Σφάλμα αιτήματος');
  }
  return data;
}

function setMessage(msg, isError = true) {
  const el = document.getElementById('messageBox');
  el.textContent = msg || '';
  el.style.color = isError ? '#8a1c1c' : '#15803d';
}

function hideGameOverPopup() {
  document.getElementById('gameOverModal')?.classList.add('hidden');
}

function showGameOverPopup(statusData) {
  const gameStatus = statusData?.status || statusData?.game_status;
  if (gameStatus !== 'ended') return;

  const winner = statusData?.result || statusData?.winner || statusData?.p_winner || '-';
  const reason = statusData?.win_reason || '';
  const key = `${gameStatus}:${winner}:${reason}`;
  if (shownGameOverKey === key) return;
  shownGameOverKey = key;

  const winnerLabel =
    winner === 'R' ? 'Red (R)' :
    winner === 'B' ? 'Blue (B)' :
    winner;

  const titleEl = document.getElementById('gameOverTitle');
  const textEl = document.getElementById('gameOverText');
  const modalEl = document.getElementById('gameOverModal');

  if (titleEl) titleEl.textContent = 'Το παιχνίδι τελείωσε!';
  if (textEl) {
    textEl.textContent = reason
      ? `Νικητής: ${winnerLabel} (${reason}).`
      : `Νικητής: ${winnerLabel}.`;
  }
  if (modalEl) modalEl.classList.remove('hidden');
}

async function joinGame() {
  const username = document.getElementById('usernameInput').value.trim();
  const color = document.getElementById('colorSelect').value;

  if (!username) {
    setMessage('Γράψε όνομα παίκτη.');
    return;
  }

  try {
    const data = await apiRequest('players.php', 'POST', { username, color });
    state.token = data.token;
    state.myColor = data.player_color;
    state.username = data.username;
    state.selectedCardId = null;
    state.selectedFrom = null;
    state.legalMoves = [];
    shownGameOverKey = null;
    lastBotTurnKey = '';
    hideGameOverPopup();

    sessionStorage.setItem('onitama_token', state.token);
    sessionStorage.setItem('onitama_color', state.myColor);
    sessionStorage.setItem('onitama_user', state.username);

    setMessage(`Συνδέθηκες ως ${state.username} (${state.myColor})`, false);
    await refreshBoard();
  } catch (err) {
    setMessage(err.message);
  }
}

async function resetGame() {
  try {
    await apiRequest('reset.php', 'POST', state.token ? { token: state.token } : null);
    state.selectedCardId = null;
    state.selectedFrom = null;
    state.legalMoves = [];
    shownGameOverKey = null;
    lastBotTurnKey = '';
    hideGameOverPopup();

    sessionStorage.removeItem('onitama_token');
    sessionStorage.removeItem('onitama_color');
    sessionStorage.removeItem('onitama_user');
    state.token = '';
    state.myColor = '';
    state.username = '';
    setMessage('Η παρτίδα έγινε reset.', false);
    await refreshBoard();
  } catch (err) {
    setMessage(err.message);
  }
}

async function fetchLegalMoves(x, y) {
  if (!state.token || !state.selectedCardId) {
    state.legalMoves = [];
    renderBoard();
    return;
  }

  try {
    const data = await apiRequest('legal_moves.php', 'GET', {
      token: state.token,
      card_id: state.selectedCardId,
      x,
      y
    });
    state.legalMoves = data.legal_moves || [];
    renderBoard();
  } catch (err) {
    state.legalMoves = [];
    renderBoard();
    setMessage(err.message);
  }
}

async function handleCellClick(x, y, cellPieceColor) {
  const isLegalTarget = state.legalMoves.some(m => m.x === x && m.y === y);

  if (isLegalTarget && state.selectedFrom && state.selectedCardId) {
    try {
      const res = await apiRequest('move.php', 'POST', {
        token: state.token,
        card_id: state.selectedCardId,
        from_x: state.selectedFrom.x,
        from_y: state.selectedFrom.y,
        to_x: x,
        to_y: y
      });
      state.selectedFrom = null;
      state.legalMoves = [];
      if (res.winner) {
        setMessage(`Νίκησε ο παίκτης ${res.winner} (${res.win_reason})!`, false);
      } else {
        setMessage('Η κίνηση εκτελέστηκε.', false);
      }
      await refreshBoard();
    } catch (err) {
      setMessage(err.message);
    }
    return;
  }

  if (state.myColor && cellPieceColor === state.myColor) {
    state.selectedFrom = { x, y };
    await fetchLegalMoves(x, y);
  } else {
    state.selectedFrom = null;
    state.legalMoves = [];
    renderBoard();
  }
}

async function handlePass() {
  if (!state.token || !state.selectedCardId) {
    setMessage('Επίλεξε πρώτα μια κάρτα σου για πάσο.');
    return;
  }
  try {
    await apiRequest('pass.php', 'POST', {
      token: state.token,
      card_id: state.selectedCardId
    });
    state.selectedFrom = null;
    state.legalMoves = [];
    setMessage('Έγινε πάσο και άλλαξε σειρά.', false);
    await refreshBoard();
  } catch (err) {
    setMessage(err.message);
  }
}

function buildMiniCardGrid(moves, holder) {
  const grid = document.createElement('div');
  grid.className = 'mini-grid';

  for (let row = 0; row < 5; row++) {
    for (let col = 0; col < 5; col++) {
      const dx = col - 2;
      const dy = 2 - row;
      const mini = document.createElement('div');
      mini.className = 'mini-cell';

      if (dx === 0 && dy === 0) {
        mini.classList.add('origin');
      } else if (Array.isArray(moves)) {
        const match = moves.some(m => {
          const mx = holder === 'B' ? -m[0] : m[0];
          const my = holder === 'B' ? -m[1] : m[1];
          return mx === dx && my === dy;
        });
        if (match) {
          mini.classList.add('move-dot');
        }
      }
      grid.appendChild(mini);
    }
  }
  return grid;
}

function renderCards(cards) {
  const redEl = document.getElementById('redCards');
  const blueEl = document.getElementById('blueCards');
  const neutralEl = document.getElementById('neutralCard');

  redEl.innerHTML = '';
  blueEl.innerHTML = '';
  neutralEl.innerHTML = '';

  cards.forEach(card => {
    const box = document.createElement('div');
    box.className = 'card-box';
    if (state.selectedCardId === card.card_id) {
      box.classList.add('selected-card');
    }

    const header = document.createElement('div');
    header.className = 'card-header';
    header.innerHTML = `<span>${card.name}</span><span>${card.holder}</span>`;
    box.appendChild(header);
    box.appendChild(buildMiniCardGrid(card.moves, card.holder));

    if (state.myColor && card.holder === state.myColor) {
      box.addEventListener('click', () => {
        state.selectedCardId = card.card_id;
        renderCards(cards);
        if (state.selectedFrom) {
          fetchLegalMoves(state.selectedFrom.x, state.selectedFrom.y);
        }
      });
    }

    if (card.holder === 'R') redEl.appendChild(box);
    else if (card.holder === 'B') blueEl.appendChild(box);
    else neutralEl.appendChild(box);
  });
}

function renderBoard() {
  const data = state.latestData;
  if (!data) return;

  const boardEl = document.getElementById('boardGrid');
  boardEl.innerHTML = '';

  const cellMap = {};
  data.board.forEach(c => {
    cellMap[`${c.x},${c.y}`] = c;
  });

  for (let y = 5; y >= 1; y--) {
    for (let x = 1; x <= 5; x++) {
      const cellData = cellMap[`${x},${y}`] || { x, y, piece_color: null, piece_type: null };
      const cellDiv = document.createElement('div');
      cellDiv.className = 'cell';

      if (x === 3 && y === 1) cellDiv.classList.add('temple-r');
      if (x === 3 && y === 5) cellDiv.classList.add('temple-b');

      if (state.selectedFrom && state.selectedFrom.x === x && state.selectedFrom.y === y) {
        cellDiv.classList.add('selected');
      }

      if (state.legalMoves.some(m => m.x === x && m.y === y)) {
        cellDiv.classList.add('legal-target');
      }

      if (cellData.piece_color && cellData.piece_type) {
        const pieceDiv = document.createElement('div');
        pieceDiv.className = `piece ${cellData.piece_color}`;
        pieceDiv.dataset.pieceType = cellData.piece_type;
        if (cellData.piece_type === 'M') {
          pieceDiv.classList.add('piece-master');
        }
        pieceDiv.textContent = cellData.piece_type;
        cellDiv.appendChild(pieceDiv);
      }

      const coords = document.createElement('span');
      coords.className = 'coords';
      coords.textContent = `${x},${y}`;
      cellDiv.appendChild(coords);

      cellDiv.addEventListener('click', () => handleCellClick(x, y, cellData.piece_color));
      boardEl.appendChild(cellDiv);
    }
  }

  renderCards(data.cards || []);

  const st = data.game_status || {};
  document.getElementById('playerInfo').textContent =
    state.myColor ? `Παίκτης: ${state.username} (${state.myColor})` : 'Παίκτης: Θεατής / Μη συνδεδεμένος';
  document.getElementById('turnInfo').textContent = `Σειρά: ${st.p_turn || '-'}`;
  document.getElementById('gameStatusInfo').textContent =
    `Κατάσταση: ${st.status || '-'}` + (st.result ? ` | Νικητής: ${st.result}` : '');

  showGameOverPopup(st);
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

document.getElementById('joinBtn').addEventListener('click', joinGame);
document.getElementById('resetBtn').addEventListener('click', resetGame);
document.getElementById('passBtn').addEventListener('click', handlePass);

document.getElementById('modalCloseBtn')?.addEventListener('click', hideGameOverPopup);
document.getElementById('modalNewGameBtn')?.addEventListener('click', resetGame);

refreshBoard();
setInterval(refreshBoard, 2000);

async function runSimpleBot() {
  const botCheckbox = document.getElementById('botToggle');
  if (!botCheckbox || !botCheckbox.checked || botBusy) return;
  if (!state.token || !state.latestData) return;

  const st = state.latestData.game_status || {};
  if (st.status === 'ended' || st.status === 'aborted' || st.status === 'aborded') return;
  if (st.p_turn !== 'B') {
    lastBotTurnKey = '';
    return;
  }

  const turnKey = `${st.status}:${st.p_turn}:${(state.latestData.board || []).map(c => `${c.x},${c.y},${c.piece_color || ''},${c.piece_type || ''}`).join('|')}`;
  if (turnKey === lastBotTurnKey) return;

  botBusy = true;
  try {
    const res = await apiRequest('bot_move.php', 'POST', {
      token: state.token
    });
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

async function playBotOnce() {
  try {
    const res = await apiRequest('bot_move.php', 'POST', { token: state.token });
    lastBotTurnKey = '';
    if (res.winner) {
      setMessage(`Νίκησε ο παίκτης ${res.winner} (${res.win_reason})!`, false);
    } else if (res.action === 'pass') {
      setMessage('Το Bot έκανε πάσο.', false);
    } else {
      setMessage('Το Bot έπαιξε.', false);
    }
    await refreshBoard();
  } catch (err) {
    setMessage(err.message);
  }
}

document.getElementById('botStepBtn')?.addEventListener('click', playBotOnce);
