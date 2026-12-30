class SaleRecord {
  const SaleRecord({
    required this.id,
    required this.saleNumber,
    required this.status,
    required this.paymentStatus,
    required this.currency,
    required this.subtotal,
    required this.discountAmount,
    required this.taxAmount,
    required this.totalAmount,
    required this.amountPaid,
    this.customerName,
    this.customerPhone,
    this.soldAt,
    this.items = const [],
    this.payments = const [],
  });

  final int id;
  final String saleNumber;
  final String status;
  final String paymentStatus;
  final String currency;
  final String subtotal;
  final String discountAmount;
  final String taxAmount;
  final String totalAmount;
  final String amountPaid;
  final String? customerName;
  final String? customerPhone;
  final DateTime? soldAt;
  final List<SaleLine> items;
  final List<SalePaymentRecord> payments;

  String get balanceDue {
    final total = _moneyToCents(totalAmount);
    final paid = _moneyToCents(amountPaid);
    return _centsToMoney(total > paid ? total - paid : 0);
  }

  bool get isPaid => paymentStatus == 'paid';

  factory SaleRecord.fromJson(Map<String, dynamic> json) {
    final id = _readInt(json['id']);
    final saleNumber = json['sale_number'];

    if (id == null || saleNumber is! String) {
      throw const FormatException('Invalid sale response.');
    }

    return SaleRecord(
      id: id,
      saleNumber: saleNumber,
      status: _readString(json['status'], 'unknown'),
      paymentStatus: _readString(json['payment_status'], 'unpaid'),
      currency: _readString(json['currency'], 'NGN'),
      subtotal: _readString(json['subtotal'], '0.00'),
      discountAmount: _readString(json['discount_amount'], '0.00'),
      taxAmount: _readString(json['tax_amount'], '0.00'),
      totalAmount: _readString(json['total_amount'], '0.00'),
      amountPaid: _readString(json['amount_paid'], '0.00'),
      customerName: _readOptionalString(json['customer_name']),
      customerPhone: _readOptionalString(json['customer_phone']),
      soldAt: _readDate(json['sold_at']),
      items: _readList(json['items'])
          .map((item) => SaleLine.fromJson(item))
          .toList(growable: false),
      payments: _readList(json['payments'])
          .map((item) => SalePaymentRecord.fromJson(item))
          .toList(growable: false),
    );
  }
}

class SaleLine {
  const SaleLine({
    required this.productName,
    required this.quantity,
    required this.unitPrice,
    required this.lineTotal,
    this.productSku,
    this.productUnit,
  });

  final String productName;
  final String? productSku;
  final String? productUnit;
  final String quantity;
  final String unitPrice;
  final String lineTotal;

  factory SaleLine.fromJson(Map<String, dynamic> json) {
    return SaleLine(
      productName: _readString(json['product_name'], 'Product'),
      productSku: _readOptionalString(json['product_sku']),
      productUnit: _readOptionalString(json['product_unit']),
      quantity: _readString(json['quantity'], '0'),
      unitPrice: _readString(json['unit_price'], '0.00'),
      lineTotal: _readString(json['line_total'], '0.00'),
    );
  }
}

class SalePaymentRecord {
  const SalePaymentRecord({
    required this.method,
    required this.amount,
    required this.paidAt,
    this.tenderedAmount,
    this.changeAmount,
    this.reference,
  });

  final String method;
  final String amount;
  final String? tenderedAmount;
  final String? changeAmount;
  final String? reference;
  final DateTime? paidAt;

  factory SalePaymentRecord.fromJson(Map<String, dynamic> json) {
    return SalePaymentRecord(
      method: _readString(json['method'], 'other'),
      amount: _readString(json['amount'], '0.00'),
      tenderedAmount: _readOptionalString(json['tendered_amount']),
      changeAmount: _readOptionalString(json['change_amount']),
      reference: _readOptionalString(json['reference']),
      paidAt: _readDate(json['paid_at']),
    );
  }
}

class SalesPage {
  const SalesPage({
    required this.items,
    required this.currentPage,
    required this.lastPage,
    required this.total,
  });

  final List<SaleRecord> items;
  final int currentPage;
  final int lastPage;
  final int total;

  factory SalesPage.fromJson(Map<String, dynamic> json) {
    final data = _readList(json['data']);
    final meta = _readMap(json['meta']);

    return SalesPage(
      items: data
          .map((item) => SaleRecord.fromJson(item))
          .toList(growable: false),
      currentPage: _readInt(meta['current_page']) ?? 1,
      lastPage: _readInt(meta['last_page']) ?? 1,
      total: _readInt(meta['total']) ?? data.length,
    );
  }
}

class SalesQuery {
  const SalesQuery({
    required this.businessId,
    this.page = 1,
    this.search,
    this.status,
    this.paymentStatus,
  });

  final int businessId;
  final int page;
  final String? search;
  final String? status;
  final String? paymentStatus;

  @override
  bool operator ==(Object other) {
    return other is SalesQuery &&
        other.businessId == businessId &&
        other.page == page &&
        other.search == search &&
        other.status == status &&
        other.paymentStatus == paymentStatus;
  }

  @override
  int get hashCode =>
      Object.hash(businessId, page, search, status, paymentStatus);
}

int? _readInt(Object? value) {
  if (value is int) return value;
  if (value is num) return value.toInt();
  if (value is String) return int.tryParse(value);
  return null;
}

String _readString(Object? value, String fallback) {
  if (value is String) return value;
  if (value is num) return value.toString();
  return fallback;
}

String? _readOptionalString(Object? value) {
  if (value == null) return null;
  if (value is String || value is num) return value.toString();
  return null;
}

DateTime? _readDate(Object? value) {
  if (value is! String) return null;
  return DateTime.tryParse(value);
}

Map<String, dynamic> _readMap(Object? value) {
  if (value is Map<String, dynamic>) return value;

  if (value is Map) {
    return value.map((key, value) => MapEntry(key.toString(), value));
  }

  return const {};
}

List<Map<String, dynamic>> _readList(Object? value) {
  if (value is! List) return const [];

  return value
      .whereType<Map>()
      .map((item) => item.map((key, value) => MapEntry(key.toString(), value)))
      .toList(growable: false);
}

int _moneyToCents(String value) {
  final match = RegExp(r'^(\d+)(?:\.(\d{1,2}))?$').firstMatch(value);

  if (match == null) return 0;

  final whole = int.tryParse(match.group(1)!) ?? 0;
  final fraction = (match.group(2) ?? '').padRight(2, '0');

  return whole * 100 + (int.tryParse(fraction) ?? 0);
}

String _centsToMoney(int cents) {
  return '${cents ~/ 100}.${(cents % 100).toString().padLeft(2, '0')}';
}
