class PurchaseRecord {
  const PurchaseRecord({
    required this.id,
    required this.purchaseNumber,
    required this.status,
    required this.paymentStatus,
    required this.currency,
    required this.subtotal,
    required this.totalAmount,
    required this.amountPaid,
    required this.orderDate,
    this.expectedDeliveryDate,
    this.notes,
    this.supplierName = 'Supplier',
    this.creatorName,
    this.itemsCount = 0,
    this.items = const [],
    this.receipts = const [],
    this.payments = const [],
  });

  final int id;
  final String purchaseNumber;
  final String status;
  final String paymentStatus;
  final String currency;
  final String subtotal;
  final String totalAmount;
  final String amountPaid;
  final DateTime? orderDate;
  final DateTime? expectedDeliveryDate;
  final String? notes;
  final String supplierName;
  final String? creatorName;
  final int itemsCount;
  final List<PurchaseItemRecord> items;
  final List<PurchaseReceiptRecord> receipts;
  final List<PurchasePaymentRecord> payments;

  String get balanceDue {
    final total = _moneyCents(totalAmount);
    final paid = _moneyCents(amountPaid);
    return _moneyString(total > paid ? total - paid : 0);
  }

  bool get canCancel =>
      status != 'cancelled' &&
      receipts.isEmpty &&
      payments.isEmpty &&
      _moneyCents(amountPaid) == 0;

  factory PurchaseRecord.fromJson(Map<String, dynamic> json) {
    final id = _asInt(json['id']);
    final number = json['purchase_number'];
    if (id == null || number is! String) {
      throw const FormatException('Invalid purchase response.');
    }

    final supplier = _asMap(json['supplier']);
    final creator = _asMap(json['creator']);
    final itemList = _asList(json['items']);
    final receiptList = _asList(json['receipts']);
    final paymentList = _asList(json['payments']);

    return PurchaseRecord(
      id: id,
      purchaseNumber: number,
      status: _asString(json['status'], 'unknown'),
      paymentStatus: _asString(json['payment_status'], 'unpaid'),
      currency: _asString(json['currency'], 'NGN'),
      subtotal: _asString(json['subtotal'], '0.00'),
      totalAmount: _asString(json['total_amount'], '0.00'),
      amountPaid: _asString(json['amount_paid'], '0.00'),
      orderDate: _asDate(json['order_date']),
      expectedDeliveryDate: _asDate(json['expected_delivery_date']),
      notes: _asOptionalString(json['notes']),
      supplierName: _asString(supplier['name'], 'Supplier'),
      creatorName: _asOptionalString(creator['name']),
      itemsCount: _asInt(json['items_count']) ?? itemList.length,
      items: itemList.map(PurchaseItemRecord.fromJson).toList(growable: false),
      receipts: receiptList
          .map(PurchaseReceiptRecord.fromJson)
          .toList(growable: false),
      payments: paymentList
          .map(PurchasePaymentRecord.fromJson)
          .toList(growable: false),
    );
  }
}

class PurchaseItemRecord {
  const PurchaseItemRecord({
    required this.id,
    required this.productName,
    required this.productSku,
    required this.unit,
    required this.quantityOrdered,
    required this.quantityReceived,
    required this.unitCost,
    required this.lineTotal,
  });

  final int id;
  final String productName;
  final String productSku;
  final String unit;
  final String quantityOrdered;
  final String quantityReceived;
  final String unitCost;
  final String lineTotal;

  double get outstandingQuantity {
    final ordered = double.tryParse(quantityOrdered) ?? 0;
    final received = double.tryParse(quantityReceived) ?? 0;
    return (ordered - received).clamp(0, double.infinity).toDouble();
  }

  factory PurchaseItemRecord.fromJson(Map<String, dynamic> json) {
    final id = _asInt(json['id']);
    if (id == null) {
      throw const FormatException('Invalid purchase line.');
    }
    return PurchaseItemRecord(
      id: id,
      productName: _asString(json['product_name'], 'Product'),
      productSku: _asString(json['product_sku'], ''),
      unit: _asString(json['unit'], 'unit'),
      quantityOrdered: _asString(json['quantity_ordered'], '0.000'),
      quantityReceived: _asString(json['quantity_received'], '0.000'),
      unitCost: _asString(json['unit_cost'], '0.00'),
      lineTotal: _asString(json['line_total'], '0.00'),
    );
  }
}

class PurchaseReceiptRecord {
  const PurchaseReceiptRecord({
    required this.receiptNumber,
    required this.locationName,
    required this.receivedAt,
    this.deliveryReference,
    this.notes,
    this.items = const [],
  });

  final String receiptNumber;
  final String locationName;
  final DateTime? receivedAt;
  final String? deliveryReference;
  final String? notes;
  final List<Map<String, dynamic>> items;

  factory PurchaseReceiptRecord.fromJson(Map<String, dynamic> json) {
    final location = _asMap(json['location']);
    return PurchaseReceiptRecord(
      receiptNumber: _asString(json['receipt_number'], 'Receipt'),
      locationName: _asString(location['name'], 'Stock location'),
      receivedAt: _asDate(json['received_at']),
      deliveryReference: _asOptionalString(json['supplier_delivery_reference']),
      notes: _asOptionalString(json['notes']),
      items: _asList(json['items']),
    );
  }
}

class PurchasePaymentRecord {
  const PurchasePaymentRecord({
    required this.method,
    required this.amount,
    required this.paidAt,
    this.reference,
    this.notes,
    this.recorderName,
  });

  final String method;
  final String amount;
  final DateTime? paidAt;
  final String? reference;
  final String? notes;
  final String? recorderName;

  factory PurchasePaymentRecord.fromJson(Map<String, dynamic> json) {
    final recorder = _asMap(json['recorder']);
    return PurchasePaymentRecord(
      method: _asString(json['method'], 'other'),
      amount: _asString(json['amount'], '0.00'),
      paidAt: _asDate(json['paid_at']),
      reference: _asOptionalString(json['reference']),
      notes: _asOptionalString(json['notes']),
      recorderName: _asOptionalString(recorder['name']),
    );
  }
}

class PurchasePage {
  const PurchasePage({
    required this.items,
    required this.currentPage,
    required this.lastPage,
    required this.total,
  });

  final List<PurchaseRecord> items;
  final int currentPage;
  final int lastPage;
  final int total;

  factory PurchasePage.fromJson(Map<String, dynamic> json) {
    final rows = _asList(json['data']);
    final meta = _asMap(json['meta']);
    return PurchasePage(
      items: rows.map(PurchaseRecord.fromJson).toList(growable: false),
      currentPage: _asInt(meta['current_page']) ?? 1,
      lastPage: _asInt(meta['last_page']) ?? 1,
      total: _asInt(meta['total']) ?? rows.length,
    );
  }
}

class PurchaseQuery {
  const PurchaseQuery({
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
  bool operator ==(Object other) =>
      other is PurchaseQuery &&
      other.businessId == businessId &&
      other.page == page &&
      other.search == search &&
      other.status == status &&
      other.paymentStatus == paymentStatus;

  @override
  int get hashCode =>
      Object.hash(businessId, page, search, status, paymentStatus);
}

int? _asInt(Object? value) {
  if (value is int) return value;
  if (value is num) return value.toInt();
  if (value is String) return int.tryParse(value);
  return null;
}

String _asString(Object? value, String fallback) {
  if (value is String) return value;
  if (value is num) return value.toString();
  return fallback;
}

String? _asOptionalString(Object? value) {
  if (value == null) return null;
  if (value is String || value is num) return value.toString();
  return null;
}

DateTime? _asDate(Object? value) {
  if (value is! String || value.isEmpty) return null;
  return DateTime.tryParse(value);
}

Map<String, dynamic> _asMap(Object? value) {
  if (value is Map<String, dynamic>) return value;
  if (value is Map) {
    return value.map((key, item) => MapEntry(key.toString(), item));
  }
  return const {};
}

List<Map<String, dynamic>> _asList(Object? value) {
  if (value is! List) return const [];
  return value
      .whereType<Map>()
      .map((item) => item.map((key, entry) => MapEntry(key.toString(), entry)))
      .toList(growable: false);
}

int _moneyCents(String value) {
  final match = RegExp(r'^(\d+)(?:\.(\d{1,2}))?$').firstMatch(value);
  if (match == null) return 0;
  final whole = int.tryParse(match.group(1)!) ?? 0;
  final fraction = (match.group(2) ?? '').padRight(2, '0');
  return whole * 100 + (int.tryParse(fraction) ?? 0);
}

String _moneyString(int cents) =>
    '${cents ~/ 100}.${(cents % 100).toString().padLeft(2, '0')}';
