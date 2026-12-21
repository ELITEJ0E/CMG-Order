export class LoyaltyAccount {

    accId:number;
    accPhone:string;
    accName:string;
    accTier:number;
    accEmailAddress:string;
    accDob:string;
    accGender:string;
    accAddressId:string;
    accAddress:string;
    accLastLogin:string;
    accLoginLogId:string;
    accStatus:string;
    accCreateDate:string;
    accLastUpdateDate:string;
    dataStamp:string;
    accKey:string;
    accKey2:string;
    accKey3:string;
    accKey4:string;
    accLoyaltyPointsBalance:number;
    accLoyaltyPointsLastUpdate:string;

    constructor(
      accId:number,
      accPhone:string,
      accName:string,
      accTier:number,
      accEmailAddress:string,
      accDob:string,
      accGender:string,
      accAddressId:string,
      accAddress:string,
      accLastLogin:string,
      accLoginLogId:string,
      accStatus:string,
      accCreateDate:string,
      accLastUpdateDate:string,
      dataStamp:string,
      accKey:string,
      accKey2:string,
      accKey3:string,
      accKey4:string,
      accLoyaltyPointsBalance:number,
      accLoyaltyPointsLastUpdate:string
 ) {
      this.accId = accId;
      this.accPhone = accPhone;
      this.accName = accName;
      this.accTier = accTier;
      this.accLastLogin = accLastLogin;
      this.accEmailAddress = accEmailAddress;
      this.accDob = accDob;
      this.accGender = accGender;
      this.accAddressId = accAddressId;
      this.accAddress = accAddress;
      this.accLoginLogId = accLoginLogId;
      this.accStatus = accStatus;
      this.accCreateDate = accCreateDate;
      this.accLastUpdateDate = accLastUpdateDate;
      this.dataStamp = dataStamp;
      this.accKey = accKey;
      this.accKey2 = accKey2;
      this.accKey3 = accKey3;
      this.accKey4 = accKey4;
      this.accLoyaltyPointsBalance = accLoyaltyPointsBalance;
      this.accLoyaltyPointsLastUpdate = accLoyaltyPointsLastUpdate;
  }
  }
   