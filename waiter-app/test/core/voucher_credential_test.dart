import 'package:flutter_test/flutter_test.dart';
import 'package:giftcard_waiter/core/api/waiter_api.dart';

void main() {
  final String code = 'GCPV1.${'A' * 43}';

  test('a bare voucher QR is taken as it is', () {
    expect(voucherCredentialOf(' $code '), code);
  });

  test('a gift link QR gives the voucher code after #', () {
    expect(voucherCredentialOf('https://app.giftcardpro.at/gift#$code'), code);
  });

  test('anything else is not a voucher', () {
    expect(voucherCredentialOf('https://example.com/other#$code'), isNull);
    expect(voucherCredentialOf('GCPL1.${'A' * 43}'), isNull);
    expect(voucherCredentialOf('https://app.giftcardpro.at/gift#GCPV1.short'), isNull);
  });
}
