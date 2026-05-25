<?php
function handlePetRoute(string $subpath, string $method, array $input, string $token): void {
    global $pdo;

    // Authenticate all pet routes
    if (empty($token)) {
        http_response_code(401);
        echo json_encode(['message' => 'No token provided']);
        return;
    }
    $user = validate_jwt($token);
    if (!$user) {
        http_response_code(403);
        echo json_encode(['message' => 'Invalid or expired token']);
        return;
    }

    // Extract any numeric ID from path
    $pet_id = null;
    $action = '';
    if (preg_match('/^(\d+)(\/.*)?$/', ltrim($subpath, '/'), $matches)) {
        $pet_id = $matches[1];
        $action = $matches[2] ?? '';
    }

    // Routing
    switch (true) {
        // GET /api/pets/search?q=...
        case $subpath === 'search' && $method === 'GET':
            $q = $_GET['q'] ?? '';
            $like = "%$q%";
            if ($user['role'] === 'admin') {
                $stmt = $pdo->prepare(
                    "SELECT p.*, u.name as owner_name, u.contact as owner_contact
                     FROM pets p JOIN users u ON p.owner_id = u.id
                     WHERE p.name LIKE ? OR p.species LIKE ? OR u.name LIKE ?
                     ORDER BY p.created_at DESC"
                );
                $stmt->execute([$like, $like, $like]);
            } else {
                $stmt = $pdo->prepare(
                    "SELECT p.*, u.name as owner_name, u.contact as owner_contact
                     FROM pets p JOIN users u ON p.owner_id = u.id
                     WHERE p.owner_id = ? AND (p.name LIKE ? OR p.species LIKE ?)
                     ORDER BY p.created_at DESC"
                );
                $stmt->execute([$user['id'], $like, $like]);
            }
            echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
            break;

        // GET /api/pets/lost
        case $subpath === 'lost' && $method === 'GET':
            $stmt = $pdo->prepare(
                "SELECT p.*, u.name as owner_name, u.contact as owner_contact
                 FROM pets p JOIN users u ON p.owner_id = u.id
                 WHERE p.status = 'lost'
                 ORDER BY p.last_seen_date DESC"
            );
            $stmt->execute();
            echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
            break;

        // GET /api/pets
        case empty($subpath) && $method === 'GET':
            if ($user['role'] === 'admin') {
                $stmt = $pdo->query(
                    "SELECT p.*, u.name as owner_name, u.contact as owner_contact
                     FROM pets p JOIN users u ON p.owner_id = u.id
                     ORDER BY p.created_at DESC"
                );
            } else {
                $stmt = $pdo->prepare(
                    "SELECT p.*, u.name as owner_name, u.contact as owner_contact
                     FROM pets p JOIN users u ON p.owner_id = u.id
                     WHERE p.owner_id = ?
                     ORDER BY p.created_at DESC"
                );
                $stmt->execute([$user['id']]);
            }
            echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
            break;

        // GET /api/pets/:id
        case $pet_id && $method === 'GET' && empty($action):
            $stmt = $pdo->prepare(
                "SELECT p.*, u.name as owner_name, u.contact as owner_contact
                 FROM pets p JOIN users u ON p.owner_id = u.id
                 WHERE p.id = ?"
            );
            $stmt->execute([$pet_id]);
            $pet = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($pet) {
                echo json_encode($pet);
            } else {
                http_response_code(404);
                echo json_encode(['message' => 'Pet not found']);
            }
            break;

        // POST /api/pets
        case empty($subpath) && $method === 'POST':
            $name = $input['name'] ?? '';
            $species = $input['species'] ?? '';
            if (empty($name) || empty($species)) {
                http_response_code(400);
                echo json_encode(['message' => 'Name and species required']);
                return;
            }
            $stmt = $pdo->prepare(
                "INSERT INTO pets (owner_id, name, species, breed, color, sex, age, microchip, address)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $stmt->execute([
                $user['id'],
                $name,
                $species,
                $input['breed'] ?? null,
                $input['color'] ?? null,
                $input['sex'] ?? null,
                $input['age'] ?? null,
                $input['microchip'] ?? null,
                $input['address'] ?? null
            ]);
            http_response_code(201);
            echo json_encode(['success' => true, 'pet_id' => $pdo->lastInsertId()]);
            break;

        // POST /api/pets/:id/report-lost
        case $pet_id && $action === '/report-lost' && $method === 'POST':
            $stmt = $pdo->prepare('SELECT * FROM pets WHERE id = ?');
            $stmt->execute([$pet_id]);
            $pet = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$pet) {
                http_response_code(404);
                echo json_encode(['message' => 'Pet not found']);
                return;
            }
            if ($user['role'] !== 'admin' && $pet['owner_id'] != $user['id']) {
                http_response_code(403);
                echo json_encode(['message' => 'Not authorized']);
                return;
            }

            $last_seen = $input['last_seen'] ?? null;
            $details = $input['details'] ?? null;

            $pdo->prepare("UPDATE pets SET status = 'lost', last_seen_location = ?, last_seen_date = CURDATE() WHERE id = ?")
                ->execute([$last_seen, $pet_id]);

            $pdo->prepare("INSERT INTO lost_reports (pet_id, reporter_name, last_seen_location, details) VALUES (?, ?, ?, ?)")
                ->execute([$pet_id, $user['name'], $last_seen, $details]);

            echo json_encode(['success' => true]);
            break;

        // POST /api/pets/:id/report-found
        case $pet_id && $action === '/report-found' && $method === 'POST':
            $pdo->prepare("UPDATE pets SET status = 'active', last_seen_location = NULL, last_seen_date = NULL WHERE id = ?")
                ->execute([$pet_id]);
            echo json_encode(['success' => true]);
            break;

        // PUT /api/pets/:id/status
        case $pet_id && $action === '/status' && $method === 'PUT':
            if ($user['role'] !== 'admin') {
                http_response_code(403);
                echo json_encode(['message' => 'Admin only']);
                return;
            }
            $status = $input['status'] ?? '';
            if (!in_array($status, ['active', 'lost', 'deceased'])) {
                http_response_code(400);
                echo json_encode(['message' => 'Invalid status']);
                return;
            }
            $pdo->prepare("UPDATE pets SET status = ? WHERE id = ?")->execute([$status, $pet_id]);
            echo json_encode(['success' => true]);
            break;

        // DELETE /api/pets/:id
        case $pet_id && empty($action) && $method === 'DELETE':
            if ($user['role'] !== 'admin') {
                http_response_code(403);
                echo json_encode(['message' => 'Admin only']);
                return;
            }
            $pdo->prepare("DELETE FROM pets WHERE id = ?")->execute([$pet_id]);
            echo json_encode(['success' => true]);
            break;

        default:
            http_response_code(404);
            echo json_encode(['message' => 'Pet endpoint not found']);
    }
}
?>