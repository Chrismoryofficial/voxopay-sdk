// Verify a VoxoPay webhook in C# (.NET 6+), base library only.
//
//   dotnet run --project examples/other/csharp   # checks the shared test vector
//
// ASP.NET Core: enable buffering, read Request.Body to a byte[], then call
// VoxoPayWebhook.Verify(body, Request.Headers["X-Voxo-Signature"], secret).
using System;
using System.Collections.Generic;
using System.Security.Cryptography;
using System.Text;

public static class VoxoPayWebhook
{
    public static bool Verify(byte[] rawBody, string? header, string secret, long toleranceSeconds = 300, long? nowSeconds = null)
    {
        if (string.IsNullOrEmpty(header)) return false;
        long timestamp = -1;
        var signatures = new List<string>();
        foreach (var part in header.Split(','))
        {
            var pair = part.Trim().Split('=', 2);
            if (pair.Length != 2) continue;
            if (pair[0] == "t" && long.TryParse(pair[1], out var t)) timestamp = t;
            if (pair[0] == "v1") signatures.Add(pair[1].ToLowerInvariant());
        }
        if (timestamp < 0 || signatures.Count == 0) return false;
        var now = nowSeconds ?? DateTimeOffset.UtcNow.ToUnixTimeSeconds();
        if (Math.Abs(now - timestamp) > toleranceSeconds) return false;

        var prefix = Encoding.UTF8.GetBytes(timestamp + ".");
        var signed = new byte[prefix.Length + rawBody.Length];
        Buffer.BlockCopy(prefix, 0, signed, 0, prefix.Length);
        Buffer.BlockCopy(rawBody, 0, signed, prefix.Length, rawBody.Length);
        using var hmac = new HMACSHA256(Encoding.UTF8.GetBytes(secret));
        var expected = Encoding.UTF8.GetBytes(Convert.ToHexString(hmac.ComputeHash(signed)).ToLowerInvariant());

        foreach (var signature in signatures)
        {
            if (CryptographicOperations.FixedTimeEquals(expected, Encoding.UTF8.GetBytes(signature))) return true;
        }
        return false;
    }

    public static int Main()
    {
        var body = Encoding.UTF8.GetBytes("{\"id\":\"evt_test_1\",\"type\":\"charge.succeeded\",\"data\":{\"charge\":{\"id\":\"txn_test_1\",\"status\":\"SUCCEEDED\"}}}");
        const string header = "t=1767000000,v1=5df6452ff38bf57979834f3c4b0f07c0d70f3ad84a13b68a0af252ebedb50080";
        if (!Verify(body, header, "whsec_test_vector", 300, 1767000000)) { Console.WriteLine("FAIL: test vector rejected"); return 1; }
        var tampered = Encoding.UTF8.GetBytes(Encoding.UTF8.GetString(body) + " ");
        if (Verify(tampered, header, "whsec_test_vector", 300, 1767000000)) { Console.WriteLine("FAIL: tampered body accepted"); return 1; }
        Console.WriteLine("ok");
        return 0;
    }
}
