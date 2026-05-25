<?php
function handleAuthRoute(string $subpath, string $method, array $input, string $token): void {
    global $pdo;

    switch (true) {
        // POST /api/auth/register
        case $subpath === 'register' && $method === 'POST':
            $name = $input['name'] ?? '';
            $email = $input['email'] ?? '';
            $password = $input['password'] ?? '';
            $contact = $input['contact'] ?? '';

            if (empty($name) || empty($email) || empty($password)) {
                http_response_code(400);
                echo json_encode(['message' => 'Name, email, and password are required']);
                return;
            }

            $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ?');
            $stmt->execute([$email]);
            if ($stmt->fetch()) {
                http_response_code(409);
                echo json_encode(['message' => 'Email already exists']);
                return;
            }

            $hash = password_hash($password, PASSWORD_BCRYPT);
            $stmt = $pdo->prepare('INSERT INTO users (name, email, password_hash, role, contact) VALUES (?, ?, ?, ?, ?)');
            $stmt->execute([$name, $email, $hash, 'resident', $contact ?: null]);

            http_response_code(201);
            echo json_encode(['success' => true, 'user_id' => $pdo->lastInsertId()]);
            break;

        // POST /api/auth/login
        case $subpath === 'login' && $method === 'POST':
            $email = $input['email'] ?? '';
            $password = $input['password'] ?? '';

            if (empty($email) || empty($password)) {
                http_response_code(400);
                echo json_encode(['message' => 'Email and password are required']);
                return;
            }

            $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ?');
            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$user || !password_verify($password, $user['password_hash'])) {
                http_response_code(401);
                echo json_encode(['message' => 'Invalid email or password']);
                return;
            }

            $payload = [
                'id' => (int)$user['id'],
                'role' => $user['role'],
                'name' => $user['name'],
                'email' => $user['email'],
                'contact' => $user['contact'],
            ];
            $jwt = generate_jwt($payload);

            echo json_encode([
                'success' => true,
                'token' => $jwt,
                'user' => $payload
            ]);
            break;

        // GET /api/auth/me
        case $subpath === 'me' && $method === 'GET':
            if (empty($token)) {
                http_response_code(401);
                echo json_encode(['message' => 'No token provided']);
                return;
            }
            $payload = validate_jwt($token);
            if (!$payload) {
                http_response_code(403);
                echo json_encode(['message' => 'Invalid or expired token']);
                return;
            }
            echo json_encode(array_merge(['logged_in' => true], $payload));
            break;

        default:
            http_response_code(404);
            echo json_encode(['message' => 'Auth endpoint not found']);
    }
}
?>