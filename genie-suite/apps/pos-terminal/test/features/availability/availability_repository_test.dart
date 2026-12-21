// What the server answers to an availability change, and what it is sent.
import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/features/availability/data/availability_repository.dart';
import 'package:pos_terminal/features/availability/domain/sale_channel.dart';

import '../../helpers/api_container.dart';
import '../../helpers/fake_http.dart';

const _item = '0193a5c0-0000-7000-8000-000000000001';
const _staff = '0193a5c0-0000-7000-8000-000000000002';

void main() {
  late ApiHarness api;
  late ResponseBody Function(RequestOptions) answer;

  setUp(() {
    answer = (_) => jsonBody(200, {
      'item_id': _item,
      'pos': true,
      'kiosk': false,
      'mini_program': true,
      'mobile_app': true,
      'catalog_version': 'v2',
    });
    api = ApiHarness(respond: (options) => answer(options));
  });

  Future<AvailabilityResult> set(ItemChannels changes) => api.container
      .read(availabilityRepositoryProvider)
      .set(_item, changes, staffId: _staff);

  Object? sent() {
    final data = api.adapter.requests.single.data;
    return data is String ? jsonDecode(data) : data;
  }

  test('one channel sends one key, and the answer is all four', () async {
    final result = await set({SaleChannel.kiosk: false});
    final request = api.adapter.requests.single;
    expect(request.method, 'PUT');
    expect(request.uri.path, '/api/terminal/v1/availability/$_item');
    expect(sent(), {'staff_id': _staff, 'kiosk': false});
    expect((result as AvailabilitySet).channels, {
      SaleChannel.pos: true,
      SaleChannel.kiosk: false,
      SaleChannel.miniProgram: true,
      SaleChannel.mobileApp: true,
    });
  });

  test('every channel sends four', () async {
    await set({for (final channel in SaleChannel.values) channel: false});
    expect(sent(), {
      'staff_id': _staff,
      'pos': false,
      'kiosk': false,
      'mini_program': false,
      'mobile_app': false,
    });
  });

  test('training refuses it', () async {
    answer = (_) => problemBody(409, 'training_mode');
    expect(await set({SaleChannel.pos: false}), isA<AvailabilityTraining>());
  });

  test('no answer is offline', () async {
    answer = unreachable;
    expect(await set({SaleChannel.pos: false}), isA<AvailabilityOffline>());
  });

  for (final (status, code) in [
    (404, 'not_found'),
    (409, 'another_conflict'),
    (422, 'staff_not_found'),
    (422, 'validation_failed'),
    (429, 'too_many_requests'),
    (500, 'server_error'),
    (503, 'service_unavailable'),
  ]) {
    test('$status $code is a failure', () async {
      answer = (_) => problemBody(status, code);
      expect(await set({SaleChannel.pos: false}), isA<AvailabilityFailed>());
    });
  }

  test('a 200 that cannot be read is a failure', () async {
    answer = (_) => jsonBody(200, {'item_id': _item});
    expect(await set({SaleChannel.pos: false}), isA<AvailabilityFailed>());
  });
}
