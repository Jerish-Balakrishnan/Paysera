# Secure Fund Transfer API

A production-ready Symfony API for secure and reliable fund transfers between accounts.

## Enhanced Security
- **Payload Encryption (Privacy)**: All request bodies are encrypted using **AES-256-GCM**. This ensures that the sensitive financial data is not human-readable during transit, even if intercepted.
- **HMAC Signatures (Integrity & Authenticity)**: Requests must include an `X-Signature` header, which is a `HMAC-SHA256` hash of the encrypted payload and a timestamp. This proves the request came from a trusted client and wasn't tampered with.
- **Replay Protection**: The `X-Timestamp` header is verified against the server time. Requests older than 5 minutes are rejected.
- **Global Exception Handling**: All security and business logic errors are returned as structured JSON responses.

## Installation & Setup

1. **Clone the repository**:
   ```bash
   git clone <repository-url>
   cd paysera
   ```

2. **Build and start the environment**:
   ```bash
   docker-compose up -d --build
   ```

3. **Install dependencies**:
   ```bash
   docker exec -it paysera_php composer install
   ```

4. **Run migrations**:
   ```bash
   docker exec -it paysera_php php bin/console doctrine:migrations:migrate --no-interaction
   ```

## Usage

### Security Headers
Every request must include:
- `X-Timestamp`: Current Unix timestamp.
- `X-Signature`: `HMAC-SHA256(encrypted_payload + timestamp, CLIENT_SECRET)`.
- `Idempotency-Key`: A unique UUID for the request.

### Transfer Funds
**Endpoint**: `POST /api/v1/transfers`
**Body**: AES-256-GCM encrypted JSON payload (Base64 encoded).

**Example Payload (Before Encryption)**:
```json
{
  "fromAccountId": "uuid-source",
  "toAccountId": "uuid-destination",
  "amount": "100.00",
  "currency": "EUR"
}
```

**Successful Response (201 Created)**:
```json
{
  "id": "uuid-transfer",
  "status": "success",
  "amount": "100.00",
  "currency": "EUR",
  "created_at": "2026-06-07T21:00:00+00:00"
}
```


## Running Tests

### Unit Tests
```bash
docker exec -it paysera_php php bin/phpunit tests/Unit
```

### Integration Tests
```bash
docker exec -it paysera_php php bin/phpunit tests/Integration
```

## Architecture Decisions

### Pessimistic Locking
We chose **Pessimistic Locking** (`SELECT FOR UPDATE`) because financial transfers require immediate and strict consistency. By locking the rows at the start of the transaction, we ensure that no other process can modify the balances until the current transfer is complete, effectively preventing race conditions under high load.

### Consistent Locking Order
To prevent deadlocks (where Transaction A locks Account 1 and waits for Account 2, while Transaction B locks Account 2 and waits for Account 1), the service sorts account IDs and acquires locks in a deterministic order.

### Idempotency
Financial operations must be idempotent. We use a Redis-backed cache to store the result of a transfer associated with an `Idempotency-Key`. If a client retries a request with the same key, the API returns the original result without performing the transfer again.

### Precision
All money values are handled as strings and processed using the `bcmath` extension to ensure decimal precision, which is critical for financial applications.

---
**Time spent**: ~3 hours
**AI Tools used**: Gemini CLI
