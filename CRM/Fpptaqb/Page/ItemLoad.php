<?php
use CRM_Fpptaqb_ExtensionUtil as E;

class CRM_Fpptaqb_Page_ItemLoad extends CRM_Core_Page {

  public function run() {
    $type = CRM_Utils_Request::retrieveValue('type', 'String');
    $id = CRM_Utils_Request::retrieveValue('id', 'Int');
    switch ($type) {
      case 'inv':
        CRM_Utils_System::setTitle(E::ts('Load Invoice'));
        try {
          $invoiceLoad = _fpptaqb_civicrmapi('FpptaqbStepthruInvoice', 'load', ['id' => $id]);
          $content = ($invoiceLoad['values']['text'] ?? NULL);
          $this->assign('content', $content);
        }
        catch (API_Exception | CiviCRM_API3_Exception $e) {
          $this->assign('apiError', $e->getMessage());
        }
        break;

      case 'pmt':
        CRM_Utils_System::setTitle(E::ts('Load Payment'));
        try {
          $paymentLoad = _fpptaqb_civicrmapi('FpptaqbStepthruPayment', 'load', ['id' => $id]);
          $content = ($paymentLoad['values']['text'] ?? NULL);
          $this->assign('content', $content);
        }
        catch (API_Exception | CiviCRM_API3_Exception $e) {
          $this->assign('apiError', $e->getMessage());
        }
        break;

      case 'cm':
        CRM_Utils_System::setTitle(E::ts('Load Credit Memo'));
        try {
          $creditmemoLoad = _fpptaqb_civicrmapi('FpptaqbStepthruCreditmemo', 'load', ['id' => $id]);
          $content = ($creditmemoLoad['values']['text'] ?? NULL);
          $this->assign('content', $content);
        }
        catch (API_Exception | CiviCRM_API3_Exception $e) {
          $this->assign('apiError', $e->getMessage());
        }
        break;

      default:
        CRM_Core_Error::statusBounce('Invalid type; must be "inv", "pmt", or "cm".');
    }

    parent::run();
  }

}
