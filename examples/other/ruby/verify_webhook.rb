# Verify a VoxoPay webhook in Ruby, standard library only.
#
#   ruby examples/other/ruby/verify_webhook.rb   # checks the shared test vector
#
# Rails: VoxoPayWebhook.verify!(request.raw_post, request.headers["X-Voxo-Signature"], secret)
require "openssl"

module VoxoPayWebhook
  class SignatureError < StandardError; end

  def self.verify!(raw_body, header, secret, tolerance: 300, now: Time.now.to_i)
    parts = header.to_s.split(",").map { |p| p.strip.split("=", 2) }.select { |p| p.size == 2 }
    timestamp = parts.find { |k, _| k == "t" }&.last
    signatures = parts.select { |k, _| k == "v1" }.map { |_, v| v.downcase }
    raise SignatureError, "malformed signature header" unless timestamp&.match?(/\A\d+\z/) && !signatures.empty?
    raise SignatureError, "timestamp outside the tolerance" if (now - timestamp.to_i).abs > tolerance

    expected = OpenSSL::HMAC.hexdigest("SHA256", secret, "#{timestamp}.#{raw_body}")
    # Constant-time comparison.
    return true if signatures.any? { |s| s.bytesize == expected.bytesize && OpenSSL.fixed_length_secure_compare(s, expected) }

    raise SignatureError, "signature does not match"
  end
end

if $PROGRAM_NAME == __FILE__
  body = '{"id":"evt_test_1","type":"charge.succeeded","data":{"charge":{"id":"txn_test_1","status":"SUCCEEDED"}}}'
  header = "t=1767000000,v1=5df6452ff38bf57979834f3c4b0f07c0d70f3ad84a13b68a0af252ebedb50080"
  VoxoPayWebhook.verify!(body, header, "whsec_test_vector", now: 1_767_000_000)
  begin
    VoxoPayWebhook.verify!(body + " ", header, "whsec_test_vector", now: 1_767_000_000)
    abort "FAIL: tampered body accepted"
  rescue VoxoPayWebhook::SignatureError
  end
  puts "ok"
end
