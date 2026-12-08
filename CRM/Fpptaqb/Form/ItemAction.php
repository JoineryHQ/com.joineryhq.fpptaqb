<?php
use CRM_Fpptaqb_ExtensionUtil as E;

class CRM_Fpptaqb_Form_ItemAction extends CRM_Core_Form {

  protected $_type;
  protected $_id;
  protected $_itemaction;

  public function preProcess() {
    // Prefer existing form state over incoming request parameters.
    foreach ([
      'type' => 'String',
      'id' => 'Positive',
      'itemaction' => 'String',
    ] as $name => $dataType) {
      $value = $this->get($name);
      if ($value === NULL) {
        $value = CRM_Utils_Request::retrieve($name, $dataType, $this, TRUE);
        $this->set($name, $value);
      }
      $this->{'_' . $name} = $value;
    }

    // Validate permitted type/action combinations.
    $allowedActions = [
      'inv' => ['unhold', 'unsync'],
      'pmt' => ['unhold'],
      'cm' => ['unhold'],
    ];

    if (!in_array($this->_itemaction, $allowedActions[$this->_type] ?? [], TRUE)) {
      throw new CRM_Core_Exception(E::ts('Invalid item type, or invalid action for the given type.'));
    }

    if ($this->_id <= 0) {
      throw new CRM_Core_Exception(E::ts('Invalid item ID.'));
    }

    parent::preProcess();
  }

  public function buildQuickForm() {
    $id = $this->_id;

    if ($this->_itemaction === 'unsync') {
      $title = E::ts('Undo Mock Sync');
      $message = E::ts(
        'Are you sure, undo the mock synchronization of contribution %1 and its associated payments?',
        [1 => $id]
      );
    }
    else {
      switch ($this->_type) {
        case 'inv':
          $title = E::ts('Un-hold Invoice');
          $message = E::ts(
            'Are you sure, un-hold contribution %1?',
            [1 => $id]
          );
          break;

        case 'pmt':
          $title = E::ts('Un-hold Payment');
          $message = E::ts(
            'Are you sure, un-hold payment %1?',
            [1 => $id]
          );
          break;

        case 'cm':
          $title = E::ts('Un-hold Credit Memo');
          $message = E::ts(
            'Are you sure, un-hold credit memo %1?',
            [1 => $id]
          );
          break;
      }
    }

    $this->setTitle($title);
    $this->assign('confirmationMessage', $message);

    $this->addButtons([
      [
        'type' => 'submit',
        'name' => E::ts('Confirm'),
        'isDefault' => TRUE,
      ],
      [
        'type' => 'cancel',
        'name' => E::ts('Cancel'),
      ],
    ]);

    parent::buildQuickForm();
  }

  public function postProcess() {
    $id = $this->_id;

    switch ($this->_itemaction) {
      case 'unhold':
        switch ($this->_type) {
          case 'inv':
            $this->unholdInvoice($id);
            $msg = E::ts('Contribution %1 has been un-held.', [1 => $id]);
            break;

          case 'pmt':
            $this->unholdPayment($id);
            $msg = E::ts('Payment %1 has been un-held.', [1 => $id]);
            break;

          case 'cm':
            $this->unholdCreditmemo($id);
            $msg = E::ts('Credit memo %1 has been un-held.', [1 => $id]);
            break;
        }
        break;

      case 'unsync':
        $this->unsyncInvoice($id);
        $msg = E::ts('Contribution %1 has been un-synced.', [1 => $id]);
        break;
    }

    if (!empty($msg)) {
      CRM_Core_Session::setStatus($msg, E::ts('Success'), 'success');
    }

    parent::postProcess();
  }

  protected function unholdInvoice($id) {
    $contributionInvId = _fpptaqb_civicrmapi(
      'FpptaquickbooksContributionInvoice',
      'getValue',
      [
        'contribution_id' => $id,
        'quickbooks_id' => ['IS NULL' => 1],
        'return' => 'id',
      ]
    );

    _fpptaqb_civicrmapi('FpptaquickbooksContributionInvoice', 'delete', [
      'id' => $contributionInvId,
      // Additional parameters used by CRM_Fpptaqb_APIWrappers_Log.
      'contribution_id' => $id,
      'log_reason' => 'itemaction=unhold',
    ]);
  }

  protected function unholdPayment($id) {
    $trxnPaymentId = _fpptaqb_civicrmapi(
      'FpptaquickbooksTrxnPayment',
      'getValue',
      [
        'financial_trxn_id' => $id,
        'quickbooks_id' => ['IS NULL' => 1],
        'return' => 'id',
      ]
    );

    _fpptaqb_civicrmapi('FpptaquickbooksTrxnPayment', 'delete', [
      'id' => $trxnPaymentId,
      // Additional parameters used by CRM_Fpptaqb_APIWrappers_Log.
      'financial_trxn_id' => $id,
      'log_reason' => 'itemaction=unhold',
    ]);
  }

  protected function unholdCreditmemo($id) {
    _fpptaqb_civicrmapi('FpptaquickbooksTrxnCreditmemo', 'create', [
      'id' => $id,
      'quickbooks_id' => 0,
    ]);
  }

  protected function unsyncInvoice($id) {
    $transaction = new CRM_Core_Transaction();

    try {
      // Get the contributionInvoice, if any.
      $contributionInvGet = _fpptaqb_civicrmapi(
        'FpptaquickbooksContributionInvoice',
        'get',
        [
          'sequential' => 1,
          'contribution_id' => $id,
        ]
      );

      if ($contributionInvGet['count'] != 1) {
        throw new CRM_Core_Exception(E::ts(
          'No action taken, because this contribution (id=%1) has not yet been synced.',
          [1 => $id]
        ));
      }

      $contributionInv = $contributionInvGet['values'][0];

      // Only mock syncs may be undone.
      if ($contributionInv['is_mock'] != 1) {
        throw new CRM_Core_Exception(E::ts(
          'This contribution (id=%1) was synced to a live QuickBooks account. The sync cannot be undone.',
          [1 => $id]
        ));
      }

      // Get all financial transaction IDs for payments on this contribution.
      $financialTrxnIds = CRM_Fpptaqb_Utils_Invoice::getPaymentFinancialTrxnIds($id);
      $trxnPaymentIds = [];

      if (!empty($financialTrxnIds)) {
        $trxnPaymentGet = _fpptaqb_civicrmapi(
          'FpptaquickbooksTrxnPayment',
          'get',
          [
            'sequential' => 1,
            'financial_trxn_id' => ['IN' => $financialTrxnIds],
          ]
        );

        foreach ($trxnPaymentGet['values'] as $trxnPaymentValue) {
          // All associated payment syncs must also be mocks.
          if ($trxnPaymentValue['is_mock'] != 1) {
            throw new CRM_Core_Exception(E::ts(
              'This contribution (id=%1) has payments which were synced to a live QuickBooks account. The sync cannot be undone.',
              [1 => $id]
            ));
          }

          $trxnPaymentIds[] = $trxnPaymentValue['id'];
        }
      }

      // Delete payment sync records first, then the invoice sync record.
      foreach ($trxnPaymentIds as $trxnPaymentId) {
        _fpptaqb_civicrmapi('FpptaquickbooksTrxnPayment', 'delete', [
          'id' => $trxnPaymentId,
        ]);
      }

      _fpptaqb_civicrmapi('FpptaquickbooksContributionInvoice', 'delete', [
        'id' => $contributionInv['id'],
      ]);

      $transaction->commit();
    }
    catch (\Throwable $e) {
      $transaction->rollback();
      throw $e;
    }
  }

}
