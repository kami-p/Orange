<?php
/**
 * cart.php — Session cart endpoint (Orange Tech)
 *
 * All responses are JSON. The cart is stored entirely in $_SESSION['cart']
 * as an array of item objects, so no DB write is needed for most operations.
 *
 * Supported actions (sent as JSON body with 'action' key):
 *  get     — Return the current cart contents
 *  add     — Add an item (or increment its quantity if already present)
 *  update  — Increment or decrement an item's quantity (removes at 0)
 *  remove  — Remove an item completely by ID
 *  clear   — Empty the entire cart
 *  reorder — Re-populate the cart from a past order (requires DB lookup)
 *
 * All actions return the full updated cart so the JS caller can re-render
 * without needing a separate 'get' call.
 */
session_start();
header('Content-Type: application/json; charset=utf-8');

// Decode the raw JSON body once; all action handlers read from $data
$data   = json_decode(file_get_contents('php://input'), true) ?? [];
$action = $data['action'] ?? '';

// Initialise the cart array in the session if it doesn't exist yet
if (!isset($_SESSION['cart'])) $_SESSION['cart'] = [];

/**
 * Emit a JSON response and halt execution.
 *
 * @param array $payload Associative array to encode as JSON
 */
function cartResp(array $payload): void {
    echo json_encode($payload);
    exit;
}

/**
 * Build the standard cart-state payload returned after every mutation.
 *
 * @return array { ok: true, cart: array }
 */
function cartState(): array {
    return ['ok' => true, 'cart' => $_SESSION['cart']];
}

// ── GET ─────────────────────────────────────────────────────────────────────────
// Read-only: returns the current cart without modifying the session.
// Used on page load to hydrate the cart sidebar.
// Returns: JSON { ok: true, cart: [] }
if ($action === 'get') {
    cartResp(cartState());
}

// ── ADD ─────────────────────────────────────────────────────────────────────────
// Adds one unit of an item to the cart.
// If an item with the same ID already exists, its quantity is incremented by 1.
// Otherwise a new cart row is appended with quantity = 1.
// The name and image are HTML-escaped before storage to prevent XSS if ever
// rendered without escaping on the client side.
// Expects: JSON { action: 'add', item: { id, name, price, category, ... } }
// Returns: JSON { ok: true, cart: [] }
if ($action === 'add') {
    $item = $data['item'] ?? null;
    if (!$item || empty($item['id'])) cartResp(['ok' => false, 'message' => 'Item invalide.']);

    $id       = (int) $item['id'];
    $category = $item['category'] ?? '';
    $found = false;

    // Match by ID AND category (produits and services can share numeric IDs)
    foreach ($_SESSION['cart'] as &$row) {
        if ((int)$row['id'] === $id && $row['category'] === $category) {
            $row['quantity'] += 1;
            $found = true;
            break;
        }
    }
    unset($row);   // Break the reference to avoid accidental side-effects

    if (!$found) {
        // New item: append a sanitised copy to the cart
        $_SESSION['cart'][] = [
            'id'            => $id,
            'name'          => htmlspecialchars($item['name'] ?? ''),   // Escape for safe output
            'price'         => (float) ($item['price'] ?? 0),
            'category'      => $item['category'] ?? '',
            'categoryLabel' => $item['categoryLabel'] ?? '',
            'description'   => $item['description'] ?? '',
            'image'         => $item['image'] ?? '',
            'quantity'      => 1,
        ];
    }
    cartResp(cartState());
}

// ── UPDATE QUANTITY ─────────────────────────────────────────────────────────
// Applies a relative quantity change (typically +1 or -1) to an existing item.
// If the resulting quantity drops to 0 or below, the item is removed entirely.
// array_splice is used instead of unset to re-index the array so JSON
// encoding produces an array ([]) rather than an object ({}).
// Expects: JSON { action: 'update', id: int, change: int }
// Returns: JSON { ok: true, cart: [] }
if ($action === 'update') {
    $id       = (int) ($data['id']     ?? 0);
    $category = $data['category'] ?? '';
    $change   = (int) ($data['change'] ?? 0);   // Positive = increase, negative = decrease

    foreach ($_SESSION['cart'] as $k => &$row) {
        if ((int)$row['id'] === $id && $row['category'] === $category) {
            $row['quantity'] += $change;
            // Remove the item if quantity reaches zero or goes negative
            if ($row['quantity'] <= 0) array_splice($_SESSION['cart'], $k, 1);
            break;
        }
    }
    unset($row);   // Break the reference
    cartResp(cartState());
}

// ── REMOVE ───────────────────────────────────────────────────────────────────
// Removes an item from the cart by ID regardless of its current quantity.
// array_filter + array_values ensures the session array stays numerically
// indexed so JSON encoding always yields a JSON array, never an object.
// Expects: JSON { action: 'remove', id: int }
// Returns: JSON { ok: true, cart: [] }
if ($action === 'remove') {
    $id       = (int) ($data['id'] ?? 0);
    $category = $data['category'] ?? '';
    $_SESSION['cart'] = array_values(array_filter($_SESSION['cart'], fn($r) => !((int)$r['id'] === $id && $r['category'] === $category)));
    cartResp(cartState());
}

// ── CLEAR ────────────────────────────────────────────────────────────────────
// Empties the cart entirely. Called after a successful checkout or when the
// user manually clears the cart via the UI.
// Returns: JSON { ok: true, cart: [] }
if ($action === 'clear') {
    $_SESSION['cart'] = [];   // Replace with an empty array (no need to unset each item)
    cartResp(cartState());
}

// ── REORDER ─────────────────────────────────────────────────────────────────
// Rebuilds the session cart from the line items of a previous order.
// Fetches each produit/service row individually to get current names and prices.
// Items that already exist in the cart have their quantity increased by the
// historical quantity; new items are appended.
// This does NOT authenticate: caller (profile.php JS) must ensure the order
// belongs to the session user before calling this action.
// Expects: JSON { action: 'reorder', id_commande: int }
// Returns: JSON { ok: true, cart: [] }
if ($action === 'reorder') {
    $orderId = (int) ($data['id_commande'] ?? 0);
    if (!$orderId) cartResp(['ok' => false, 'error' => 'ID commande invalide.']);
    
    // DB is only needed for reorder, so require it lazily here
    require_once __DIR__ . '/../db_config.php';
    
    try {
        // Fetch all line items for this order (produit or service, one per row)
        $stmt = $pdo->prepare("
            SELECT lc.id_produit, lc.id_service, lc.quantite, lc.prix_unitaire
            FROM ligne_commande lc
            WHERE lc.id_commande = ?
        ");
        $stmt->execute([$orderId]);
        $lines = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        if (empty($lines)) cartResp(['ok' => false, 'error' => 'Commande vide ou introuvable.']);
        
        // Process each line item: resolve product details then merge into the cart
        foreach ($lines as $line) {
            $itemData = null;
            
            if ($line['id_produit']) {
                // This line item is a produit — fetch its current details
                $produitStmt = $pdo->prepare("SELECT id_produit, nom_produit, prix, description, image FROM produit WHERE id_produit = ?");
                $produitStmt->execute([$line['id_produit']]);
                $produit = $produitStmt->fetch(PDO::FETCH_ASSOC);
                
                if ($produit) {
                    $itemData = [
                        'id'            => (int) $produit['id_produit'],
                        'name'          => htmlspecialchars($produit['nom_produit']),
                        'price'         => (float) $produit['prix'],
                        'category'      => 'produit',
                        'categoryLabel' => 'PRODUIT',
                        'description'   => $produit['description'] ?? '',
                        'image'         => $produit['image'] ?? '',
                        'quantity'      => (int) $line['quantite'],
                    ];
                }
            } elseif ($line['id_service']) {
                $serviceStmt = $pdo->prepare("SELECT id_service, nom_service, prix, image FROM service WHERE id_service = ?");
                $serviceStmt->execute([$line['id_service']]);
                $service = $serviceStmt->fetch(PDO::FETCH_ASSOC);
                
                if ($service) {
                    $itemData = [
                        'id'            => (int) $service['id_service'],
                        'name'          => htmlspecialchars($service['nom_service']),
                        'price'         => (float) $service['prix'],
                        'category'      => 'service',
                        'categoryLabel' => 'SERVICE',
                        'description'   => $service['nom_service'],
                        'image'         => $service['image'] ?? '',
                        'quantity'      => (int) $line['quantite'],   // Restore original quantity
                    ];
                }
            }
            
            // Merge into the session cart if the product was found in the DB
            if ($itemData) {
                $id    = $itemData['id'];
                $found = false;
                
                // Match by both ID and category (a produit and a service can share the same numeric ID)
                foreach ($_SESSION['cart'] as &$row) {
                    if ((int)$row['id'] === $id && $row['category'] === $itemData['category']) {
                        $row['quantity'] += $itemData['quantity'];   // Stack quantities
                        $found = true;
                        break;
                    }
                }
                unset($row);   // Break the reference
                
                if (!$found) {
                    $_SESSION['cart'][] = $itemData;   // Append as a new cart entry
                }
            }
        }
        
        cartResp(cartState());
        
    } catch (Exception $e) {
        // Catch any DB error and return a safe generic message (don't expose internals)
        cartResp(['ok' => false, 'error' => 'Erreur lors de la récupération de la commande.']);
    }
}

// ── Unknown action fallback ─────────────────────────────────────────────────
// Reached only when the 'action' value is missing or unrecognised.
cartResp(['ok' => false, 'message' => 'Action inconnue.']);
