// Verify a VoxoPay webhook in Java 11+, standard library only.
//
//   java examples/other/java/VerifyWebhook.java   # checks the shared test vector
//
// Spring: read the body as byte[] (@RequestBody byte[] body) and pass
// request.getHeader("X-Voxo-Signature").
import java.nio.charset.StandardCharsets;
import java.security.MessageDigest;
import java.util.ArrayList;
import java.util.List;
import javax.crypto.Mac;
import javax.crypto.spec.SecretKeySpec;

public final class VerifyWebhook {
    public static boolean verify(byte[] rawBody, String header, String secret, long toleranceSeconds, long nowSeconds) throws Exception {
        if (header == null) return false;
        long timestamp = -1;
        List<String> signatures = new ArrayList<>();
        for (String part : header.split(",")) {
            String[] pair = part.trim().split("=", 2);
            if (pair.length != 2) continue;
            if (pair[0].equals("t") && pair[1].matches("\\d+")) timestamp = Long.parseLong(pair[1]);
            if (pair[0].equals("v1")) signatures.add(pair[1].toLowerCase());
        }
        if (timestamp < 0 || signatures.isEmpty()) return false;
        if (Math.abs(nowSeconds - timestamp) > toleranceSeconds) return false;

        Mac mac = Mac.getInstance("HmacSHA256");
        mac.init(new SecretKeySpec(secret.getBytes(StandardCharsets.UTF_8), "HmacSHA256"));
        mac.update((timestamp + ".").getBytes(StandardCharsets.UTF_8));
        byte[] digest = mac.doFinal(rawBody);
        StringBuilder hex = new StringBuilder();
        for (byte b : digest) hex.append(String.format("%02x", b));
        byte[] expected = hex.toString().getBytes(StandardCharsets.UTF_8);

        for (String signature : signatures) {
            if (MessageDigest.isEqual(expected, signature.getBytes(StandardCharsets.UTF_8))) return true; // constant time
        }
        return false;
    }

    public static void main(String[] args) throws Exception {
        byte[] body = "{\"id\":\"evt_test_1\",\"type\":\"charge.succeeded\",\"data\":{\"charge\":{\"id\":\"txn_test_1\",\"status\":\"SUCCEEDED\"}}}".getBytes(StandardCharsets.UTF_8);
        String header = "t=1767000000,v1=5df6452ff38bf57979834f3c4b0f07c0d70f3ad84a13b68a0af252ebedb50080";
        if (!verify(body, header, "whsec_test_vector", 300, 1767000000L)) throw new AssertionError("test vector rejected");
        byte[] tampered = (new String(body, StandardCharsets.UTF_8) + " ").getBytes(StandardCharsets.UTF_8);
        if (verify(tampered, header, "whsec_test_vector", 300, 1767000000L)) throw new AssertionError("tampered body accepted");
        System.out.println("ok");
    }
}
