// Verify a VoxoPay webhook in Go, standard library only.
//
//	go run examples/other/go/verify_webhook.go   # checks the shared test vector
//
// In an http.Handler: body, _ := io.ReadAll(r.Body); then
// Verify(body, r.Header.Get("X-Voxo-Signature"), secret, 300, time.Now()).
package main

import (
	"crypto/hmac"
	"crypto/sha256"
	"encoding/hex"
	"errors"
	"fmt"
	"os"
	"strconv"
	"strings"
	"time"
)

// Verify checks the X-Voxo-Signature header against the raw request body.
func Verify(rawBody []byte, header, secret string, toleranceSeconds int64, now time.Time) error {
	var timestamp int64 = -1
	var signatures []string
	for _, part := range strings.Split(header, ",") {
		key, value, ok := strings.Cut(strings.TrimSpace(part), "=")
		if !ok {
			continue
		}
		switch key {
		case "t":
			if t, err := strconv.ParseInt(value, 10, 64); err == nil {
				timestamp = t
			}
		case "v1":
			signatures = append(signatures, strings.ToLower(value))
		}
	}
	if timestamp < 0 || len(signatures) == 0 {
		return errors.New("malformed signature header")
	}
	if age := now.Unix() - timestamp; age > toleranceSeconds || age < -toleranceSeconds {
		return errors.New("timestamp outside the tolerance")
	}

	mac := hmac.New(sha256.New, []byte(secret))
	mac.Write([]byte(strconv.FormatInt(timestamp, 10) + "."))
	mac.Write(rawBody)
	expected := hex.EncodeToString(mac.Sum(nil))

	for _, signature := range signatures {
		if hmac.Equal([]byte(expected), []byte(signature)) { // constant time
			return nil
		}
	}
	return errors.New("signature does not match")
}

func main() {
	body := []byte(`{"id":"evt_test_1","type":"charge.succeeded","data":{"charge":{"id":"txn_test_1","status":"SUCCEEDED"}}}`)
	header := "t=1767000000,v1=5df6452ff38bf57979834f3c4b0f07c0d70f3ad84a13b68a0af252ebedb50080"
	at := time.Unix(1767000000, 0)

	if err := Verify(body, header, "whsec_test_vector", 300, at); err != nil {
		fmt.Println("FAIL: test vector rejected:", err)
		os.Exit(1)
	}
	if Verify(append(body, ' '), header, "whsec_test_vector", 300, at) == nil {
		fmt.Println("FAIL: tampered body accepted")
		os.Exit(1)
	}
	fmt.Println("ok")
}
